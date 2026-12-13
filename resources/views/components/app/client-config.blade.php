@props(['emailVerificationComplete', 'publicLanguages' => null, 'hostedPreviewAccounts' => null])

@if (!empty($emailVerificationComplete))
    <meta name="email-verification" content="complete" />
@endif
@isset($publicLanguages)
    <script id="public-languages" type="application/json">@json($publicLanguages)</script>
@endisset
@if (app()->environment(['local', 'testing']))
    <script id="development-sign-in" type="application/json">@json(config('identity.development_sign_in'))</script>
@elseif (!empty($hostedPreviewAccounts))
    <script id="preview-sign-in" type="application/json">@json($hostedPreviewAccounts)</script>
@endif
