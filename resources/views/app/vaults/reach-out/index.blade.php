{{-- The few people to call next: those not heard from in a while, without anybody already planned. --}}
{{-- @var \App\ViewModels\Vaults\ReachOutViewModel $viewModel --}}
@php
  $vault = $viewModel->vault();
  $people = $viewModel->people();
  $planned = $viewModel->planned();
@endphp
<x-shell :title="__('Reach out')">
  <x-slot:breadcrumb>
    <x-breadcrumb.vault :vault="$vault" :items="[['label' => __('Reach out')]]" />
  </x-slot:breadcrumb>

  <x-slot:sidebar>
    <x-vault.sidebar :user="$viewModel->user()" :vault="$vault" current="reach-out" />
  </x-slot:sidebar>

  <x-page-header :title="__('Reach out')" :description="__('People you have not spoken to for a while. Anybody you have plans with is left out.')" />

  @error('about')
    <p role="alert" class="text-sm text-ink">{{ $message }}</p>
  @enderror

  <div class="space-y-3">
    @forelse ($people as $person)
      <section class="space-y-3 rounded-lg border border-hairline bg-card p-4" aria-labelledby="person-{{ $person['id'] }}">
        <div>
          <h2 id="person-{{ $person['id'] }}" class="text-base font-semibold text-ink">
            <a href="{{ $person['url'] }}" data-turbo="true" class="focus-ring">{{ $person['name'] }}</a>
          </h2>
          <p class="text-sm text-muted">{{ $person['lastInTouch'] }}</p>
          @if ($person['lastTime'] !== null)
            <p class="mt-1 text-sm">{{ $person['lastTime'] }}</p>
          @endif
        </div>

        <x-form method="post" :action="$person['talkedUrl']" class="flex flex-wrap items-center gap-2">
          <input name="about" maxlength="1000" autocomplete="off" aria-label="{{ __('What you talked about with :name', ['name' => $person['name']]) }}" placeholder="{{ __('What you talked about (optional)') }}" class="min-h-10 min-w-0 flex-1 basis-52 rounded-md border border-hairline-strong bg-canvas px-3 text-base text-ink focus-ring-field" />
          <x-button.secondary>{{ __('We talked') }}</x-button.secondary>
          @if ($person['phone'] !== null)
            <x-button :href="'tel:'.preg_replace('/[^0-9+]/', '', $person['phone'])">{{ __('Call') }}</x-button>
          @endif
        </x-form>
      </section>
    @empty
      <x-empty-state icon="phone" :title="__('Nobody is waiting')" :description="__('You are in touch with everybody you want to be.')" />
    @endforelse
  </div>

  @if ($planned !== [])
    <section class="mt-6 text-sm" aria-labelledby="already-planned">
      <h2 id="already-planned" class="font-semibold text-ink">{{ __('Already planned') }}</h2>
      <ul>
        @foreach ($planned as $plan)
          <li class="py-1"><span class="text-muted">{{ $plan['day'] }}</span> {{ $plan['names'] }}</li>
        @endforeach
      </ul>
    </section>
  @endif
</x-shell>
