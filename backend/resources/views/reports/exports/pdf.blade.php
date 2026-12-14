<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>EBPAWOS Report</title>
    <style>
        @page {
            margin: 35px 40px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            color: #334155;
            font-size: 11px;
            line-height: 1.5;
        }

        .header {
            border-bottom: 3px solid #285CA3;
            padding-bottom: 14px;
            margin-bottom: 22px;
        }

        .brand {
            color: #142D4E;
            font-size: 21px;
            font-weight: bold;
            margin: 0;
        }

        .subtitle {
            color: #64748b;
            margin-top: 4px;
        }

        .metadata {
            margin-top: 12px;
            color: #64748b;
            font-size: 9px;
        }

        h2 {
            color: #142D4E;
            font-size: 14px;
            margin-top: 22px;
            margin-bottom: 9px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 5px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }

        th, td {
            border: 1px solid #e2e8f0;
            padding: 8px;
            text-align: left;
        }

        th {
            background-color: #142D4E;
            color: #ffffff;
            font-weight: bold;
        }

        .metric-grid td {
            width: 50%;
        }

        .metric-label {
            color: #64748b;
            font-size: 9px;
        }

        .metric-value {
            color: #142D4E;
            font-size: 16px;
            font-weight: bold;
        }

        .empty {
            color: #94a3b8;
            font-style: italic;
        }

        .footer {
            border-top: 1px solid #e2e8f0;
            padding-top: 8px;
            margin-top: 25px;
            color: #94a3b8;
            font-size: 9px;
            text-align: center;
        }
    </style>
</head>
<body>

    <div class="header">
        <h1 class="brand">EBPAWOS</h1>
        <div class="subtitle">Enterprise Business Process Automation and Workflow Orchestration System</div>

        <div class="metadata">
            Generated: {{ $generatedAt->format('d M Y, h:i A') }}<br>
            Reporting Period:
            {{ $filters['date_from'] ?? 'All dates' }}
            to
            {{ $filters['date_to'] ?? 'All dates' }}
        </div>
    </div>

    @if($reportData['show_request_reports'])
        <h2>Request Overview</h2>

        <table class="metric-grid">
            <tr>
                <td>
                    <div class="metric-label">Total Requests</div>
                    <div class="metric-value">
                        {{ number_format($reportData['request_summary']['total'] ?? 0) }}
                    </div>
                </td>
                <td>
                    <div class="metric-label">Pending Requests</div>
                    <div class="metric-value">
                        {{ number_format($reportData['request_summary']['pending'] ?? 0) }}
                    </div>
                </td>
            </tr>
        </table>

        <h2>Request Status Breakdown</h2>
        @if(count($reportData['status_breakdown'] ?? []) > 0)
            <table>
                <thead>
                    <tr>
                        <th>Request Status</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($reportData['status_breakdown'] as $item)
                        <tr>
                            <td>{{ $item['label'] }}</td>
                            <td>{{ number_format($item['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="empty">No request status data available.</p>
        @endif

        <h2>Request Type Breakdown</h2>
        @if(count($reportData['type_breakdown'] ?? []) > 0)
            <table>
                <thead>
                    <tr>
                        <th>Request Type</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($reportData['type_breakdown'] as $item)
                        <tr>
                            <td>{{ $item['label'] }}</td>
                            <td>{{ number_format($item['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="empty">No request type data available.</p>
        @endif

        <h2>Monthly Request Trend</h2>
        @if(count($reportData['monthly_trend'] ?? []) > 0)
            <table>
                <thead>
                    <tr>
                        <th>Month</th>
                        <th>Total Requests</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($reportData['monthly_trend'] as $item)
                        <tr>
                            <td>
                                {{ \Carbon\Carbon::createFromFormat('Y-m', $item['period'])->format('F Y') }}
                            </td>
                            <td>{{ number_format($item['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="empty">No monthly request data available.</p>
        @endif

        <h2>Approval Activity</h2>
        @if(count($reportData['approval_activity'] ?? []) > 0)
            <table>
                <thead>
                    <tr>
                        <th>Approval Action</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($reportData['approval_activity'] as $item)
                        <tr>
                            <td>{{ $item['label'] }}</td>
                            <td>{{ number_format($item['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="empty">No approval activity available.</p>
        @endif
    @endif

    @if($reportData['show_onboarding_reports'])
        <h2>Employee Onboarding Overview</h2>

        <table>
            <thead>
                <tr>
                    <th>Metric</th>
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Total Employees</td>
                    <td>{{ number_format($reportData['onboarding']['total_employees'] ?? 0) }}</td>
                </tr>
                <tr>
                    <td>Active Accounts</td>
                    <td>{{ number_format($reportData['onboarding']['active_accounts'] ?? 0) }}</td>
                </tr>
                <tr>
                    <td>Pending Activation</td>
                    <td>{{ number_format($reportData['onboarding']['pending_activation'] ?? 0) }}</td>
                </tr>
                <tr>
                    <td>Invitations Sent</td>
                    <td>{{ number_format($reportData['onboarding']['invitations_sent'] ?? 0) }}</td>
                </tr>
                <tr>
                    <td>Pending Invitations</td>
                    <td>{{ number_format($reportData['onboarding']['pending_invitations'] ?? 0) }}</td>
                </tr>
            </tbody>
        </table>
    @endif

    <div class="footer">
        EBPAWOS — System-generated report. Information is subject to the current reporting permissions.
    </div>

</body>
</html>