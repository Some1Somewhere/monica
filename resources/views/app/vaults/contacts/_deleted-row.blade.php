{{-- One deleted person, when they went, and the way to bring them back. --}}
{{--
  @var array{id: string, name: string, deletedAt: \Carbon\CarbonInterface, deleted: string, restoreUrl: string, refusal: string|null} $row
--}}
<div class="flex w-full flex-wrap items-center gap-x-4 gap-y-2 border-b border-hairline px-4 py-3.5 last:border-b-0">
  <div class="flex min-w-0 flex-1 items-center gap-2.25">
    <x-contact-avatar :name="$row['name']" :size="26" />

    <div class="flex min-w-0 flex-col">
      <span class="truncate text-base font-semibold text-ink">{{ $row['name'] }}</span>

      <x-timestamp :at="$row['deletedAt']" class="text-xs text-muted">{{ $row['deleted'] }}</x-timestamp>

      @if ($row['refusal'] !== null)
        <span id="restore-refusal-{{ $row['id'] }}" class="text-xs text-body">{{ $row['refusal'] }}</span>
      @endif
    </div>
  </div>

  @if ($row['refusal'] === null)
    <x-form method="put" :action="$row['restoreUrl']" class="flex-none">
      <x-button.secondary size="small" :aria-label="__('Restore :name', ['name' => $row['name']])">{{ __('Restore') }}</x-button.secondary>
    </x-form>
  @else
    <x-button.secondary type="button" size="small" :aria-label="__('Restore :name', ['name' => $row['name']])" aria-disabled="true" aria-describedby="restore-refusal-{{ $row['id'] }}" class="flex-none">
      {{ __('Restore') }}
    </x-button.secondary>
  @endif
</div>
