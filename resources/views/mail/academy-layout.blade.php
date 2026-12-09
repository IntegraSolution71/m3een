@php($rtl = in_array(app()->getLocale(), config('m3een.rtl_locales'), true))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $academyName }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:Tahoma,Arial,sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;padding:24px 0;">
        <tr>
            <td align="center">
                <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;text-align:{{ $rtl ? 'right' : 'left' }};">
                    <tr>
                        <td style="background:{{ $primaryColor }};padding:20px 24px;">
                            <span style="color:{{ \App\Modules\Branding\Services\Theme::readableTextOn($primaryColor) }};font-size:20px;font-weight:bold;">{{ $academyName }}</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px;color:#18181b;font-size:15px;line-height:1.7;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 24px;border-top:1px solid #e4e4e7;color:#71717a;font-size:12px;">
                            <a href="{{ $academyUrl }}" style="color:#71717a;">{{ $academyName }}</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
