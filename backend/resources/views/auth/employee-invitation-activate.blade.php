<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activate Employee Account | EBPAWOS</title>
    <link rel="icon" type="image/png" href="{{ asset('images/ebpawos-logo.png') }}">
    <style>
        * { box-sizing: border-box; }
        body { min-height: 100vh; margin: 0; padding: 48px 16px; background: #f8fafc; color: #1e293b; font-family: Arial, sans-serif; }
        main { max-width: 500px; margin: 0 auto; padding: 36px; border: 1px solid #e2e8f0; border-radius: 16px; background: #fff; box-shadow: 0 16px 36px rgba(15, 23, 42, .08); }
        .eyebrow { color: #285ca3; font-size: 12px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; }
        .brand-lockup { display: flex; align-items: center; gap: 12px; margin-bottom: 24px; }
        .brand-lockup .eyebrow { margin: 0; }
        h1 { margin: 12px 0; color: #142d4e; font-size: 26px; }
        p { font-size: 14px; line-height: 1.6; }
        .muted { color: #64748b; font-size: 12px; }
        .error { margin: 20px 0; padding: 12px; border: 1px solid #fecaca; border-radius: 8px; background: #fef2f2; color: #b91c1c; font-size: 14px; }
        form { margin-top: 24px; }
        label { display: block; margin: 16px 0 6px; font-size: 14px; font-weight: 600; }
        input { width: 100%; padding: 11px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; }
        input:focus { outline: 2px solid #bfdbfe; border-color: #285ca3; }
        button { width: 100%; margin-top: 20px; padding: 12px; border: 0; border-radius: 8px; background: #142d4e; color: #fff; font-size: 14px; font-weight: 700; cursor: pointer; }
        button:hover { background: #285ca3; }
        @media (max-width: 520px) { main { padding: 26px 20px; } }
    </style>
</head>
<body>
    <main>
        <div class="brand-lockup">
            <x-brand-logo :size="48" />
            <p class="eyebrow">EBPAWOS account activation</p>
        </div>
        <h1>Set your password</h1>
        <p>
            Hello {{ $invitation->user->name }}. Create a password to activate employee account
            <strong>{{ $invitation->user->employee_number }}</strong> using
            <strong>{{ $invitation->user->company_email }}</strong>.
        </p>
        <p class="muted">This one-time link expires {{ $invitation->expires_at->toDayDateTimeString() }}.</p>

        @if($errors->any())
        <div class="error" role="alert">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
        @endif

        <form method="POST" action="{{ route('employee-invitations.activate', ['token' => $token]) }}">
            @csrf
            <div>
                <label for="password">New password</label>
                <input id="password" name="password" type="password" required autocomplete="new-password">
            </div>
            <div>
                <label for="password_confirmation">Confirm password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
            </div>
            <p class="muted">Use at least 12 characters with uppercase and lowercase letters, a number, and a symbol.</p>
            <button type="submit">Activate account</button>
        </form>
    </main>
</body>
</html>
