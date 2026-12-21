<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/** @mixin Contact */
class DeletedContactResource extends JsonResource
{
    /** @return array<string, mixed> */
    #[Override]
    public function toArray(Request $request): array
    {
        $answer = $request->user()->inspect('restore', $this->resource);

        return [
            'type' => 'deleted_contact',
            'id' => $this->uuid,
            'attributes' => [
                'name' => $this->name,
                'is_partial' => $this->is_partial,
                'restoration_refusal' => $answer->denied() ? $answer->message() : null,
                'created_at' => $this->created_at->timestamp,
                'deleted_at' => $this->deleted_at->timestamp,
            ],
            'links' => [
                'restoration' => route('api.v1.contacts.restoration.update', [$this->vault, $this->uuid]),
                'web' => route('contacts.deleted.index', $this->vault),
            ],
        ];
    }
}
