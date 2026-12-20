<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Purchase Request {{ $purchaseRequest->request_no }}</title>
</head>
<body style="margin:0;padding:24px;background-color:#f1f5f9;font-family:'Segoe UI',Arial,sans-serif;color:#0f172a;">
    @php
        $rawPhones = (string) ($business?->phoneNumber ?? '');
        preg_match_all('/\+?\d[\d\s\-]{7,14}\d/', $rawPhones, $phoneMatches);
        $phoneNumbers = array_values(array_unique(array_map(fn ($p) => preg_replace('/[^\d+]/', '', $p), $phoneMatches[0] ?? [])));
    @endphp
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #cbd5e1;border-radius:10px;overflow:hidden;">
        <tr>
            <td style="background:#0d9488;padding:20px 24px;color:#ffffff;">
                <h1 style="margin:0;font-size:21px;font-weight:800;letter-spacing:0.3px;">
                    {{ $business?->companyName ?? 'Store' }}
                </h1>
                @if($business?->address)
                    <p style="margin:5px 0 0;font-size:12.5px;color:#f0fdfa;">{{ $business->address }}</p>
                @endif
                @if($business?->phoneNumber)
                    <p style="margin:6px 0 0;font-size:13px;font-weight:700;color:#ffffff;">
                        @if(count($phoneNumbers) > 0)
                            Mob / Tel:
                            @foreach($phoneNumbers as $pIdx => $num)
                                <a href="tel:{{ $num }}" style="color:#ffffff;text-decoration:underline;font-weight:800;">{{ $num }}</a>@if($pIdx < count($phoneNumbers) - 1), @endif
                            @endforeach
                        @else
                            Mob: {{ $business->phoneNumber }}
                        @endif
                    </p>
                @endif
            </td>
        </tr>
        <tr>
            <td style="padding:20px 24px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-bottom:16px;font-size:13px;">
                    <tr>
                        <td style="vertical-align:top;">
                            <p style="margin:0;font-size:11px;font-weight:700;text-transform:uppercase;color:#64748b;">To Vendor</p>
                            <p style="margin:4px 0 0;font-weight:700;color:#0f172a;">{{ $supplier?->name ?? $purchaseRequest->vendor_name ?? 'Vendor' }}</p>
                            @if($supplier?->phone)
                                <p style="margin:2px 0 0;color:#334155;">Phone: {{ $supplier->phone }}</p>
                            @endif
                            @if($supplier?->email)
                                <p style="margin:2px 0 0;color:#334155;">Email: {{ $supplier->email }}</p>
                            @endif
                        </td>
                        <td style="vertical-align:top;text-align:right;">
                            <p style="margin:0;font-size:11px;font-weight:700;text-transform:uppercase;color:#64748b;">Purchase Request</p>
                            <p style="margin:4px 0 0;font-weight:700;font-size:15px;color:#0d9488;">{{ $purchaseRequest->request_no }}</p>
                            <p style="margin:2px 0 0;color:#334155;">Date: {{ \Carbon\Carbon::parse($purchaseRequest->request_date)->format('d-m-Y') }}</p>
                        </td>
                    </tr>
                </table>

                <p style="margin:0 0 14px;font-size:13px;line-height:1.5;color:#334155;">
                    Hello <strong>{{ $supplier?->name ?? $purchaseRequest->vendor_name ?? 'Sir/Madam' }}</strong>,<br>
                    You have received a new Purchase Request (<strong>{{ $purchaseRequest->request_no }}</strong>) from <strong>{{ $business?->companyName ?? 'Store' }}</strong>. Please supply the following items:
                </p>

                <table width="100%" cellspacing="0" cellpadding="8" style="border-collapse:collapse;font-size:13px;border:1px solid #cbd5e1;">
                    <thead>
                        <tr style="background:#f1f5f9;color:#0f172a;text-align:left;">
                            <th style="border:1px solid #cbd5e1;width:44px;text-align:center;">SL</th>
                            <th style="border:1px solid #cbd5e1;">Product Name</th>
                            <th style="border:1px solid #cbd5e1;width:110px;">Code</th>
                            <th style="border:1px solid #cbd5e1;width:80px;text-align:center;">Qty</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($items as $idx => $item)
                            <tr>
                                <td style="border:1px solid #cbd5e1;text-align:center;">{{ $idx + 1 }}</td>
                                <td style="border:1px solid #cbd5e1;font-weight:600;">{{ $item['product_name'] }}</td>
                                <td style="border:1px solid #cbd5e1;color:#475569;">{{ $item['product_code'] ?: '-' }}</td>
                                <td style="border:1px solid #cbd5e1;text-align:center;font-weight:700;">{{ $item['qty'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <p style="margin:18px 0 0;font-size:12px;color:#475569;line-height:1.5;">
                    Kindly confirm availability, batch details, and pricing at your earliest convenience.
                </p>

                @if(count($phoneNumbers) > 0 || !empty($storeEmail))
                    <table role="presentation" width="100%" cellspacing="0" cellpadding="12" style="margin-top:16px;background:#f0fdfa;border:1px solid #5eead4;border-radius:8px;font-size:13px;">
                        <tr>
                            <td>
                                <p style="margin:0 0 6px;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:0.4px;color:#0f766e;">
                                    Store Contact (For Order Confirmation &amp; Dispatch)
                                </p>
                                @if(count($phoneNumbers) > 0)
                                    <p style="margin:3px 0;color:#0f172a;font-weight:600;">
                                        Call / Phone:
                                        @foreach($phoneNumbers as $pIdx => $num)
                                            <a href="tel:{{ $num }}" style="color:#0f766e;font-weight:800;text-decoration:none;">{{ $num }}</a>@if($pIdx < count($phoneNumbers) - 1) &nbsp;|&nbsp; @endif
                                        @endforeach
                                    </p>
                                @endif
                                @if(!empty($storeEmail))
                                    <p style="margin:3px 0;color:#0f172a;font-weight:600;">
                                        Email:
                                        <a href="mailto:{{ $storeEmail }}" style="color:#0f766e;font-weight:800;text-decoration:none;">{{ $storeEmail }}</a>
                                    </p>
                                @endif
                            </td>
                        </tr>
                    </table>
                @endif

                <p style="margin:16px 0 0;font-size:13px;color:#0f172a;">
                    Regards,<br>
                    <strong>{{ $business?->companyName ?? 'Store Team' }}</strong>
                </p>
            </td>
        </tr>
        <tr>
            <td style="background:#f8fafc;border-top:1px solid #e2e8f0;padding:12px 24px;font-size:11px;color:#64748b;text-align:center;">
                This is an automated purchase request email sent from {{ $business?->companyName ?? config('app.name') }}.
            </td>
        </tr>
    </table>
</body>
</html>
