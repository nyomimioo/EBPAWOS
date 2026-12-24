<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} | EBPAWOS</title>
    <link rel="icon" type="image/png" href="{{ asset('images/ebpawos-logo.png') }}">
    <style>
        :root {
            color-scheme: light;
            font-family: Arial, Helvetica, sans-serif;
            background: #f5f7fa;
            color: #1e293b;
        }

        * {
            box-sizing: border-box;
        }

        body {
            display: grid;
            min-height: 100vh;
            margin: 0;
            padding: 24px;
            place-items: center;
        }

        .card {
            width: min(100%, 520px);
            padding: 36px;
            border: 1px solid #dbe3ee;
            border-radius: 16px;
            background: #fff;
            box-shadow: 0 16px 40px rgb(15 34 60 / 10%);
        }

        .brand {
            margin: 0;
            color: #0f223c;
            font-size: 22px;
            font-weight: 800;
            letter-spacing: .04em;
        }

        .brand-lockup {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 28px;
        }

        .product {
            margin: 5px 0 0;
            color: #64748b;
            font-size: 13px;
        }

        .message {
            padding: 20px;
            border: 1px solid #fecaca;
            border-radius: 12px;
            background: #fff7f7;
        }

        .message h1 {
            margin: 0 0 10px;
            color: #142d4e;
            font-size: 22px;
            line-height: 1.35;
        }

        .message p {
            margin: 0;
            color: #475569;
            font-size: 15px;
            line-height: 1.6;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 24px;
        }

        .actions a {
            display: inline-block;
            padding: 11px 16px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            color: #142d4e;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
        }

        .actions a.primary {
            border-color: #142d4e;
            background: #142d4e;
            color: #fff;
        }

        .help {
            margin: 24px 0 0;
            color: #64748b;
            font-size: 13px;
            line-height: 1.5;
        }

        @media (max-width: 480px) {
            .card {
                padding: 24px;
            }
        }
    </style>
</head>
<body>
    <main class="card">
        <div class="brand-lockup">
            <x-brand-logo :size="48" />
            <div>
                <p class="brand">EBPAWOS</p>
                <p class="product">Enterprise Workflow System</p>
            </div>
        </div>

        <section class="message" role="alert" aria-live="assertive">
            <h1>{{ $title }}</h1>
            <p>{{ $message }}</p>
        </section>

        <nav class="actions" aria-label="Error page actions">
            <a class="primary" href="/login">Go to sign in</a>
            <a href="{{ url()->previous() }}">Go back</a>
        </nav>

        <p class="help">If the problem continues, contact your system administrator.</p>
    </main>
</body>
</html>
