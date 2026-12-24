{{--
  Session / CSRF 失效 → 導向登入（跨專案可複用）
  用法：
    @include('partials.session-auth-guard', [
        'loginUrl' => route('backend.login.index'),
        // 'statuses' => [401, 419],          // 預設
        // 'autoBind' => true,               // 無自訂 ajaxError 時開
    ])
--}}
@php
    $loginUrl = $loginUrl ?? url('/login');
    $statuses = $statuses ?? [401, 419];
    $autoBind = (bool) ($autoBind ?? false);
@endphp
<script>
window.SessionAuthGuardConfig = {
    loginUrl: @json($loginUrl),
    statuses: @json($statuses),
    autoBind: @json($autoBind),
};
</script>
<script src="{{ asset('js/session-auth-guard.js?v=20261113') }}"></script>
