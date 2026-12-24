<p>Hello {{ $employee->name }},</p>

<p>Your Employee Registration has been approved.</p>

<p>Employee number: <strong>{{ $employee->employee_number }}</strong></p>
<p>Company email: <strong>{{ $employee->company_email }}</strong></p>

<p><a href="{{ $activationUrl }}">Set your password and activate your account</a></p>

<p>This one-time invitation expires at {{ $expiresAt->toDayDateTimeString() }} (24 hours after issue). No password is included in this email.</p>
