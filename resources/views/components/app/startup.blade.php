@props(['loading'])

<div class="ui-container" data-size="page" data-padded="true">
  @if ($loading)
    <div id="app-startup-loading" class="space-y-4" data-test="startup-skeleton">
      <p class="text-sm text-secondary" role="status">{{ __('runtime.startup.loading') }}</p>
      <div class="space-y-4" aria-hidden="true">
        <span class="ui-skeleton" data-shape="heading" data-width="45%"></span>
        <div class="grid gap-4 sm:grid-cols-2">
          @for ($card = 0; $card < 2; $card++)
            <div class="ui-surface space-y-3 p-5">
              <span class="ui-skeleton" data-width="70%"></span>
              <span class="ui-skeleton" data-width="45%"></span>
            </div>
          @endfor
        </div>
      </div>
    </div>
  @endif
  <div id="app-startup-error" role="alert" hidden>
    <p class="text-strong">{{ __('runtime.startup.failed') }}</p>
    <x-action class="mt-3" href="" icon="refresh">{{ __('runtime.startup.retry') }}</x-action>
  </div>
</div>
