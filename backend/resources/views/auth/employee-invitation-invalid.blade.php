<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invitation Unavailable | EBPAWOS</title>
    <link rel="icon" type="image/png" href="{{ asset('images/ebpawos-logo.png') }}">
    <style>
        * { box-sizing: border-box; }
        body { min-height: 100vh; margin: 0; padding: 48px 16px; background: #f8fafc; color: #1e293b; font-family: Arial, sans-serif; }
        main { max-width: 500px; margin: 0 auto; padding: 40px 32px; border: 1px solid #e2e8f0; border-radius: 16px; background: #fff; text-align: center; box-shadow: 0 16px 36px rgba(15, 23, 42, .08); }
        h1 { color: #142d4e; font-size: 24px; }
        p { color: #475569; font-size: 14px; line-height: 1.6; }
        button { margin: 16px 0 8px; padding: 12px 18px; border: 0; border-radius: 8px; background: #142d4e; color: #fff; font-weight: 700; cursor: pointer; }
        a { display: inline-block; margin-top: 12px; color: #285ca3; font-size: 14px; font-weight: 600; text-decoration: none; }
        a:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <main>
        <x-brand-logo :size="48" style="display: block; margin: 0 auto 20px;">
        <h1>
            {{ $expired ? 'Invitation expired' : 'Invitation unavailable' }}
        </h1>
        <p>
            {{ $expired
                ? 'This activation link has expired. You can request a new invitation for an approved registration.'
                : 'This activation link is invalid, revoked, or has already been used. Contact your HR registration owner for help.' }}
        </p>
        @if($expired)
        <form method="POST" action="{{ route('employee-invitations.resend', ['token' => $token]) }}">
            @csrf
            <button type="submit">Request a new invitation</button>
        </form>
        @endif
        <a href="{{ route('login') }}">Return to sign in</a>
    </main>
</body>
</html>
