<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Vaults;

use App\Actions\RestoreContact;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Vault;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ContactRestorationController extends Controller
{
    public function update(Request $request, Vault $vault, string $contactUuid): RedirectResponse
    {
        $contact = Contact::query()
            ->onlyTrashed()
            ->where('account_id', $request->user()->account_id)
            ->where('vault_id', $vault->id)
            ->where('uuid', $contactUuid)
            ->firstOrFail();

        try {
            new RestoreContact(
                user: $request->user(),
                vault: $vault,
                contact: $contact,
            )->execute();
        } catch (AuthorizationException $e) {
            return redirect()->route('contacts.deleted.index', $vault)
                ->with('error', $e->getMessage());
        }

        return redirect()->route('contacts.show', ['vault' => $vault, 'contact' => $contact])
            ->with('status', __(':name is back.', ['name' => $contact->name]));
    }
}
