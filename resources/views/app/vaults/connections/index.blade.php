{{-- Everybody in one vault around its owner: how close they are, and who introduced whom. --}}
{{-- @var \App\ViewModels\Vaults\ConnectionsViewModel $viewModel --}}
@php
  $vault = $viewModel->vault();
  $graph = $viewModel->graph();
@endphp
<x-shell :title="__('Connections')" wide>
  <x-slot:breadcrumb>
    <x-breadcrumb.vault :vault="$vault" :items="[['label' => __('Connections')]]" />
  </x-slot:breadcrumb>

  <x-slot:sidebar>
    <x-vault.sidebar :user="$viewModel->user()" :vault="$vault" current="connections" />
  </x-slot:sidebar>

  <x-page-header :title="__('Connections')" :description="__('The nearer somebody is to the middle, the closer you are. A line shows who introduced whom.')" />

  @if ($graph['people'] === [])
    <x-empty-state icon="people" :title="__('Nobody to show yet')" :description="__('Add people to this vault and they appear here.')" />
  @else
    <div x-data="connectionsGraph(@js($graph))" @keydown.escape.window="choose(null)" class="space-y-3">
      <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
        @if ($graph['groups'] !== [])
          <label class="flex items-center gap-2">
            {{ __('Group') }}
            <select x-model="group" class="max-w-52 rounded-md border border-hairline-strong bg-card px-2 py-1.5 text-ink focus-ring-field">
              <option value="">{{ __('Any group') }}</option>
              @foreach ($graph['groups'] as $group)
                <option value="{{ $group }}">{{ $group }}</option>
              @endforeach
            </select>
          </label>
        @endif

        <label class="flex items-center gap-2">
          {{ __('Show') }}
          <select x-model.number="least" class="rounded-md border border-hairline-strong bg-card px-2 py-1.5 text-ink focus-ring-field">
            <option value="85">{{ __('The closest') }}</option>
            <option value="65">{{ __('Close and closer') }}</option>
            <option value="45">{{ __('Friends and closer') }}</option>
            <option value="0">{{ __('Everybody') }}</option>
          </select>
        </label>

        <label class="flex min-h-8 items-center gap-2"><input type="checkbox" x-model="showsRelationships" class="focus-ring" /> {{ __('Relationships') }}</label>
        <label class="flex min-h-8 items-center gap-2"><input type="checkbox" x-model="showsMyLines" class="focus-ring" /> {{ __('Lines to me') }}</label>
      </div>

      <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_17rem]">
        <div class="relative overflow-hidden rounded-lg border border-hairline bg-card">
          <svg x-ref="drawing" role="group" aria-label="{{ __('People around you. The list under the drawing holds the same information.') }}" class="connections-graph"></svg>

          <div class="absolute top-2 right-2 flex gap-1">
            <button type="button" @click="zoomBy(1 / 1.5)" aria-label="{{ __('Zoom out') }}" class="size-9 rounded-md border border-hairline-strong bg-card text-lg text-ink focus-ring">−</button>
            <button type="button" @click="zoomBy(1.5)" aria-label="{{ __('Zoom in') }}" class="size-9 rounded-md border border-hairline-strong bg-card text-lg text-ink focus-ring">+</button>
          </div>

          <div class="flex flex-wrap gap-x-4 gap-y-1 border-t border-hairline px-3 py-2 text-xs text-muted">
            @foreach ($graph['bands'] as $index => $band)
              <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full" style="background: var(--closeness-{{ $index }})"></span>{{ $band['label'] }}</span>
            @endforeach
            <span>{{ __('Dotted ring: the closeness is an estimate or is not set') }}</span>
          </div>
        </div>

        <div class="rounded-lg border border-hairline bg-card p-4 text-sm" aria-live="polite">
          <template x-if="person">
            <div class="space-y-3">
              <div>
                <h2 class="text-base font-semibold text-ink" x-text="person.name"></h2>
                <p class="text-muted" x-text="person.groups.join(', ')"></p>
              </div>
              <div>
                <h3 class="text-xs text-muted">{{ __('How you got to them') }}</h3>
                <p>
                  {{ __('You') }}<template x-for="step in pathTo(person)" :key="step.id"><span> → <button type="button" @click="choose(step)" class="underline focus-ring" x-text="step.name"></button></span></template>
                </p>
              </div>
              <div>
                <h3 class="text-xs text-muted">{{ __('First met') }}</h3>
                <p x-text="person.met ?? @js(__('Not known'))"></p>
              </div>
              <div x-show="person.scores.length > 0">
                <h3 class="text-xs text-muted">{{ __('Closeness') }}</h3>
                <template x-for="(score, index) in person.scores" :key="index">
                  <p><span x-text="monthName(monthNumber(score.month))"></span>: <strong x-text="score.score"></strong> <span x-show="score.estimate" class="text-muted">({{ __('estimate') }})</span></p>
                </template>
              </div>
              <div x-show="linksOf(person).length > 0">
                <h3 class="text-xs text-muted">{{ __('Relationships') }}</h3>
                <template x-for="link in linksOf(person)" :key="link.person.id">
                  <p><button type="button" @click="choose(link.person)" class="underline focus-ring" x-text="link.person.name"></button> <span class="text-muted" x-text="link.label"></span></p>
                </template>
              </div>
              <div x-show="introducedBy(person).length > 0">
                <h3 class="text-xs text-muted">{{ __('Introduced you to') }}</h3>
                <template x-for="other in introducedBy(person)" :key="other.id">
                  <p><button type="button" @click="choose(other)" class="underline focus-ring" x-text="other.name"></button></p>
                </template>
              </div>
              <p class="flex flex-wrap gap-x-4 gap-y-2">
                <a :href="person.url" data-turbo="true" class="font-medium underline focus-ring">{{ __('Open their page') }}</a>
                <button type="button" @click="choose(null)" class="underline focus-ring">{{ __('Show everybody') }}</button>
              </p>
            </div>
          </template>

          <template x-if="!person">
            <div class="space-y-3">
              <h2 class="text-base font-semibold text-ink" x-text="monthName(month)"></h2>
              <div>
                <h3 class="text-xs text-muted">{{ __('Closest') }}</h3>
                <template x-for="other in closest" :key="other.id">
                  <p><button type="button" @click="choose(other)" class="underline focus-ring" x-text="other.name"></button></p>
                </template>
              </div>
              <div x-show="connectors.length > 0">
                <h3 class="text-xs text-muted">{{ __('Led you to the most people') }}</h3>
                <template x-for="connector in connectors" :key="connector.person.id">
                  <p><button type="button" @click="choose(connector.person)" class="underline focus-ring" x-text="connector.person.name"></button> <span class="text-muted" x-text="connector.count"></span></p>
                </template>
              </div>
            </div>
          </template>
        </div>
      </div>

      <div class="sticky bottom-2 flex items-center gap-3 rounded-lg border border-hairline bg-card px-3 py-2 text-sm">
        <button type="button" @click="togglePlaying()" class="min-h-9 rounded-md border border-hairline-strong px-3 text-ink focus-ring" x-text="isPlaying ? @js(__('Pause')) : @js(__('Play'))"></button>
        <input type="range" x-model.number="month" @input="stop()" :min="firstMonth" :max="lastMonth" :aria-valuetext="monthName(month)" aria-label="{{ __('Month') }}" class="min-w-0 flex-1 focus-ring" />
        <output class="w-20 text-right font-medium text-ink" x-text="monthName(month)"></output>
      </div>

      <details class="rounded-lg border border-hairline bg-card px-4 py-3 text-sm">
        <summary class="cursor-pointer focus-ring">{{ __('The same as a list') }}</summary>
        <ul class="mt-2">
          <template x-for="other in present" :key="other.id">
            <li class="flex flex-wrap gap-x-2 border-b border-hairline py-1.5 last:border-b-0">
              <a :href="other.url" data-turbo="true" class="underline focus-ring" x-text="other.name"></a>
              <span class="text-muted" x-text="[scoreOf(other)?.score, other.met, byId[other.through]?.name].filter((part) => part !== undefined && part !== null).join(' · ')"></span>
            </li>
          </template>
        </ul>
      </details>
    </div>
  @endif
</x-shell>
