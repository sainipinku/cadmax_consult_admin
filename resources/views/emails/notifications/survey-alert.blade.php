<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $alertTitle }}</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; background-color: #f4f6f8; margin: 0; padding: 24px; color: #1f2937;">
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 8px; overflow: hidden; border: 1px solid #e5e7eb;">
        <tr>
            <td style="background: {{ $priority === 'critical' ? '#991b1b' : ($priority === 'important' ? '#1e3a8a' : '#0f172a') }}; color: #ffffff; padding: 18px 24px;">
                <div style="font-size: 12px; text-transform: uppercase; letter-spacing: 0.08em; opacity: 0.85;">
                    Track My Survey • {{ $categoryLabel }} • {{ strtoupper($priority) }}
                </div>
                <h2 style="margin: 6px 0 0; font-size: 20px; font-weight: 600;">{{ $alertTitle }}</h2>
            </td>
        </tr>
        <tr>
            <td style="padding: 24px;">
                <p style="margin: 0 0 16px; font-size: 15px; line-height: 1.6;">
                    {{ $alertBody }}
                </p>

                @if(!empty($alertMetadata))
                    <table width="100%" cellpadding="6" cellspacing="0" style="background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 6px; margin-bottom: 18px; font-size: 13px;">
                        @foreach($alertMetadata as $label => $value)
                            @if(is_scalar($value) && (string) $value !== '')
                                <tr>
                                    <td style="color: #6b7280; width: 38%;">{{ ucfirst(str_replace('_', ' ', (string) $label)) }}</td>
                                    <td style="color: #111827; font-weight: 500;">{{ $value }}</td>
                                </tr>
                            @endif
                        @endforeach
                    </table>
                @endif

                @if($actionUrl)
                    <a href="{{ url($actionUrl) }}" style="display: inline-block; background: #1d4ed8; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 6px; font-size: 14px; font-weight: 600;">
                        Open in Track My Survey
                    </a>
                @endif
            </td>
        </tr>
        <tr>
            <td style="background: #f9fafb; padding: 14px 24px; font-size: 12px; color: #6b7280; border-top: 1px solid #e5e7eb;">
                Track My Survey | Every Project. Every Team. Every Field Operation. Connected.
            </td>
        </tr>
    </table>
</body>
</html>
