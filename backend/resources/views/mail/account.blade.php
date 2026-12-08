<!doctype html>
<html lang="{{ app()->getLocale() }}">
<body style="margin:0;padding:24px;background:#F1F7FD;font-family:Arial,sans-serif;color:#101E34;">
  <div style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:12px;padding:24px;">
    <p style="margin:0 0 16px;font-size:20px;font-weight:bold;color:#1264E8;">TransportPro</p>
    <p>{{ __('account.hello', ['name' => $name]) }}</p>
    <p>{{ __('account.'.$type.'.body') }}</p>
    @if ($code)
      <p style="font-size:32px;font-weight:bold;letter-spacing:8px;margin:20px 0;">{{ $code }}</p>
    @endif
    @if ($url)
      <p style="margin:24px 0;"><a href="{{ $url }}" style="display:inline-block;background:#1264E8;color:#ffffff;text-decoration:none;padding:14px 22px;border-radius:10px;font-weight:bold;">{{ __('account.'.$type.'.button') }}</a></p>
    @endif
    @if ($minutes)
      <p style="color:#52647A;">{{ $minutes >= 120 ? __('account.expires_hours', ['hours' => intdiv($minutes, 60)]) : __('account.expires_minutes', ['minutes' => $minutes]) }}</p>
    @endif
    <p style="color:#52647A;font-size:13px;">{{ __('account.not_you') }}</p>
  </div>
</body>
</html>
