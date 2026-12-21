{{-- The people deleted from one vault, each with the way to bring them back. --}}
{{-- @var \App\ViewModels\Vaults\DeletedContactsViewModel $viewModel --}}
@php
  $rows = $viewModel->rows();
@endphp
<x-shell :title="$viewModel->title()">
  <x-slot:breadcrumb>
    <x-breadcrumb.vault :vault="$viewModel->vault()" :items="[['label' => __('People'), 'url' => $viewModel->peopleUrl()],
        ['label' => $viewModel->title()],]" />
  </x-slot:breadcrumb>

  <x-slot:sidebar>
    <x-vault.sidebar :user="$viewModel->user()" :vault="$viewModel->vault()" current="contacts" />
  </x-slot:sidebar>

  <x-page-header :title="$viewModel->title()" :description="__('Bringing somebody back returns them to the lists with everything they took part in, and starts their reminders again. Their share links stay revoked.')" />

  <x-list-panel
    :items="$rows"
    id="deleted-rows"
    merge="append"
    target="deleted-rows deleted-pagination"
    footer-id="deleted-pagination"
    :next-page-url="$viewModel->hasMorePages() ? $viewModel->nextPageUrl() : null"
  >
    <x-slot:empty>
      <x-empty-state :title="$viewModel->emptyTitle()">
        <x-slot:icon>
          <x-icon name="contact" :size="30" :stroke-width="1.4" />
        </x-slot:icon>

        {{ $viewModel->emptyLine() }}
      </x-empty-state>
    </x-slot:empty>

    @foreach ($rows as $row)
      @include('app.vaults.contacts._deleted-row', ['row' => $row])
    @endforeach
  </x-list-panel>
</x-shell>
