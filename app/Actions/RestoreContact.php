<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\ReminderInactiveReasonEnum;
use App\Enums\UserActionEnum;
use App\Jobs\LogUserAction;
use App\Models\Contact;
use App\Models\StructureVersion;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Bring a deleted contact back, with the reminders its deletion stopped. The share links its
 * deletion revoked stay revoked.
 */
class RestoreContact
{
    public function __construct(
        private readonly User $user,
        private readonly Vault $vault,
        private readonly Contact $contact,
    ) {}

    public function execute(): void
    {
        $this->validate();
        $this->restore();
        $this->log();
    }

    private function validate(): void
    {
        if ($this->vault->account_id !== $this->user->account_id) {
            throw new ModelNotFoundException('This vault is in another account.');
        }

        if ($this->contact->account_id !== $this->user->account_id || $this->contact->vault_id !== $this->vault->id) {
            throw new ModelNotFoundException('This contact is in another vault.');
        }

        if (! $this->contact->trashed()) {
            throw new ModelNotFoundException('This contact is not deleted.');
        }

        if ($this->contact->deleted_with_vault) {
            throw new ModelNotFoundException('This contact went with its vault.');
        }

        $this->user->authorize('restore', $this->contact);
    }

    private function restore(): void
    {
        DB::transaction(function (): void {
            $isStillDeleted = Contact::query()
                ->onlyTrashed()
                ->whereKey($this->contact->id)
                ->lockForUpdate()
                ->value('id') !== null;

            if (! $isStillDeleted) {
                throw new ModelNotFoundException('This contact is already back.');
            }

            $this->contact->restore();

            new ReactivateReminders(
                user: $this->user,
                subject: $this->contact,
                reason: ReminderInactiveReasonEnum::RecordDeleted,
            )->execute();

            Vault::query()
                ->whereKey($this->contact->vault_id)
                ->increment('contact_count');

            StructureVersion::query()
                ->whereKey($this->contact->structure_version_id)
                ->increment('record_count');
        });

        $this->contact->resendTheRecordsNamingIt();
    }

    private function log(): void
    {
        LogUserAction::dispatch(
            account: $this->user->account,
            user: $this->user,
            action: UserActionEnum::ContactRestoration,
            vault: $this->vault,
            parameters: ['name' => $this->contact->name],
            loggable: $this->contact,
        );
    }
}
