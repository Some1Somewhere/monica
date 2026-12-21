<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\RestoreContact;
use App\Http\Controllers\Controller;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use App\Models\Vault;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ContactRestorationController extends Controller
{
    public function update(Request $request, string $vault, string $contact): JsonResponse
    {
        $vault = $this->vault($request, $vault);

        $deleted = Contact::query()
            ->onlyTrashed()
            ->where('vault_id', $vault->id)
            ->where('uuid', $contact)
            ->firstOrFail();

        try {
            new RestoreContact(
                user: $request->user(),
                vault: $vault,
                contact: $deleted,
            )->execute();
        } catch (AuthorizationException $e) {
            throw ValidationException::withMessages(['contact' => $e->getMessage()]);
        }

        $restored = Contact::query()
            ->whereKey($deleted->id)
            ->with(['vault', 'structureVersion.structure.owner', 'avatar', 'birthday.field'])
            ->firstOrFail();

        return new ContactResource($restored)->response()->setStatusCode(200);
    }

    private function vault(Request $request, string $address): Vault
    {
        return $request->user()->account->vaults()
            ->addressedBy($address)
            ->firstOrFail();
    }
}
