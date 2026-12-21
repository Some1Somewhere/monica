<?php

declare(strict_types=1);

namespace App\ViewModels\Vaults;

use App\Models\Contact;
use App\Models\User;
use App\Models\Vault;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\Paginator;

class DeletedContactsViewModel
{
    public const int PER_PAGE = 25;

    /** @var Paginator<int, Contact>|null */
    private ?Paginator $contacts = null;

    public function __construct(
        private readonly User $user,
        private readonly Vault $vault,
    ) {}

    public function user(): User
    {
        return $this->user;
    }

    public function vault(): Vault
    {
        return $this->vault;
    }

    public function title(): string
    {
        return __('Deleted people');
    }

    public function peopleUrl(): string
    {
        return route('contacts.index', $this->vault);
    }

    /** @return list<array{id: string, name: string, deletedAt: CarbonInterface, deleted: string, restoreUrl: string, refusal: string|null}> */
    public function rows(): array
    {
        return array_map(function (Contact $contact): array {
            $answer = $this->user->inspect('restore', $contact);
            $deletedAt = $contact->deleted_at->setTimezone($this->user->timezone ?? 'UTC');

            return [
                'id' => $contact->uuid,
                'name' => $contact->name,
                'deletedAt' => $deletedAt,
                'deleted' => __('Deleted :when', ['when' => $deletedAt->diffForHumans()]),
                'restoreUrl' => route('contacts.restoration.update', ['vault' => $this->vault, 'contactUuid' => $contact->uuid]),
                'refusal' => $answer->denied() ? $answer->message() : null,
            ];
        }, $this->contacts()->items());
    }

    public function hasMorePages(): bool
    {
        return $this->contacts()->hasMorePages();
    }

    public function nextPageUrl(): ?string
    {
        return $this->contacts()->nextPageUrl();
    }

    public function emptyTitle(): string
    {
        return __('Nobody is deleted');
    }

    public function emptyLine(): string
    {
        return __('Somebody deleted from this vault is listed here, and can be brought back with everything they took part in.');
    }

    /** @return Paginator<int, Contact> */
    private function contacts(): Paginator
    {
        if ($this->contacts !== null) {
            return $this->contacts;
        }

        return $this->contacts = Contact::query()
            ->restorable()
            ->where('vault_id', $this->vault->id)
            ->with('structureVersion.structure.owner')
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->simplePaginate(self::PER_PAGE)
            ->withQueryString();
    }
}
