<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light">
<title>@yield('title', config('shopbridge.name'))</title>
</head>
<body style="margin:0;padding:0;background:#F1F3F7;font-family:Arial,Helvetica,sans-serif;color:#0F172A;line-height:1.55;-webkit-font-smoothing:antialiased">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F1F3F7;padding:32px 16px">
    <tr>
      <td align="center">

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #E4E7EE">

          <tr>
            <td style="height:4px;background:#FF6B5B;line-height:4px;font-size:4px">&nbsp;</td>
          </tr>

          <tr>
            <td style="padding:24px 32px 0 32px">
              <span style="font-size:15px;font-weight:bold;letter-spacing:.3px;color:#0F172A">{{ config('shopbridge.name') }}</span>
            </td>
          </tr>

          <tr>
            <td style="padding:20px 32px 8px 32px;font-size:15px;color:#0F172A">
              @yield('content')
            </td>
          </tr>

          <tr>
            <td style="padding:24px 32px 28px 32px;border-top:1px solid #EEF0F5">
              <p style="margin:0;font-size:12px;color:#6B7280;line-height:1.6">
                @hasSection('footer')
                  @yield('footer')
                @else
                  {{ \App\Support\Brand::name() }}
                @endif
              </p>
            </td>
          </tr>

        </table>

        <div style="height:16px;line-height:16px;font-size:16px">&nbsp;</div>

      </td>
    </tr>
  </table>
</body>
</html>