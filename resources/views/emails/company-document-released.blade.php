<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Company document signature requested</title>
</head>
<body style="margin:0;background:#f1f5f9;font-family:Arial,sans-serif;color:#1e293b">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr><td align="center" style="padding:24px 16px">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff">
                <tr><td style="padding:24px;background:#4f46e5;color:#ffffff">
                    <h1 style="margin:0;font-size:24px">TimeSync</h1>
                    <p style="margin-bottom:0">Company document ready for your signature</p>
                </td></tr>
                <tr><td style="padding:24px;line-height:1.6">
                    <p>Hello {{ $name }},</p>
                    <p>You have been assigned a company document to read and sign.</p>
                    <h2 style="font-size:20px">{{ $title }}</h2>
                    <p>Version {{ $version }}<br>Released: {{ $releasedAt }}</p>
                    <p style="margin:24px 0">
                        <a href="{{ $signingUrl }}" style="display:inline-block;padding:12px 20px;background:#4f46e5;color:#ffffff;text-decoration:none;border-radius:6px">Open document &amp; sign</a>
                    </p>
                    <p>Sign in to your own account, read the document, and apply your saved e-signature with explicit consent and your current password.</p>
                    <p>Opening this email or link does not sign the document. Never send your password or signature by email.</p>
                    <p style="font-size:12px;word-break:break-all">If the button does not work, open:<br><a href="{{ $signingUrl }}">{{ $signingUrl }}</a></p>
                </td></tr>
                <tr><td style="padding:16px 24px;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b">
                    Your assigned documents are also available in Company Documents in TimeSync.
                </td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
