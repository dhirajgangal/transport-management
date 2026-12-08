<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title>TransportPro — {{ __('account.page.title') }}</title>
<style>
  :root { --bg:#F1F7FD; --card:#ffffff; --text:#101E34; --muted:#52647A; --line:#C9D8EA; --danger:#B42318; }
  @media (prefers-color-scheme: dark) { :root { --bg:#101E34; --card:#172C46; --text:#F1F7FD; --muted:#B6C6DC; --line:#35506F; --danger:#FF9B91; } }
  * { box-sizing:border-box; }
  body { margin:0; padding:24px 16px; background:var(--bg); color:var(--text); font-family:system-ui,-apple-system,Roboto,"Noto Sans",sans-serif; font-size:17px; line-height:1.5; }
  main { max-width:420px; margin:0 auto; background:var(--card); border-radius:16px; padding:24px; }
  .brand { color:#1264E8; font-weight:700; font-size:20px; margin:0 0 12px; }
  @media (prefers-color-scheme: dark) { .brand { color:#38BDF8; } }
  h1 { font-size:22px; margin:0 0 8px; }
  p { color:var(--muted); margin:0 0 16px; }
  label { display:block; font-weight:600; margin:0 0 6px; }
  input[type=password], input[type=text] { width:100%; min-height:52px; margin:0 0 16px; padding:0 14px; font-size:24px; letter-spacing:6px; border:1px solid var(--line); border-radius:10px; background:transparent; color:var(--text); }
  .show { display:flex; gap:10px; align-items:center; font-weight:400; margin:0 0 16px; }
  .show input { width:22px; height:22px; }
  button { width:100%; min-height:52px; border:0; border-radius:10px; background:#1264E8; color:#fff; font-size:18px; font-weight:700; }
  .error { color:var(--danger); font-weight:600; }
</style>
</head>
<body>
<main>
  <p class="brand">TransportPro</p>
  @if ($state === 'done')
    <h1>{{ __('account.page.done_title') }}</h1>
    <p>{{ __('account.page.done') }}</p>
  @elseif ($state === 'invalid')
    <h1>{{ __('account.page.invalid_title') }}</h1>
    <p>{{ __('account.page.invalid') }}</p>
  @else
    <h1>{{ __('account.page.title') }}</h1>
    <p>{{ __('account.page.intro') }}</p>
    @if ($problem)<p class="error" role="alert">{{ __('account.page.'.$problem) }}</p>@endif
    <form method="post" action="/account/pin" autocomplete="off">
      @csrf
      <input type="hidden" name="lang" value="{{ app()->getLocale() }}">
      <input type="hidden" name="token" id="token" value="{{ $token }}">
      <label for="pin">{{ __('account.page.pin') }}</label>
      <input type="password" id="pin" name="pin" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="new-password">
      <label for="again">{{ __('account.page.again') }}</label>
      <input type="password" id="again" name="pin_confirmation" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="new-password">
      <label class="show"><input type="checkbox" id="show"> {{ __('account.page.show') }}</label>
      <button type="submit">{{ __('account.page.save') }}</button>
    </form>
    <script>
      (function () {
        var field = document.getElementById('token');
        if (location.hash.length > 1) {
          field.value = location.hash.slice(1);
          history.replaceState(null, '', location.pathname + location.search);
        }
        document.getElementById('show').addEventListener('change', function (event) {
          ['pin', 'again'].forEach(function (id) { document.getElementById(id).type = event.target.checked ? 'text' : 'password'; });
        });
      })();
    </script>
  @endif
</main>
</body>
</html>
