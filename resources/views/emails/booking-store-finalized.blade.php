<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Finalized</title>
</head>
<body style="margin:0;padding:0;background-color:#FFF8E5;font-family:Arial,Helvetica,sans-serif;color:#171717;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#FFF8E5;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background-color:#FFFFFF;border-radius:12px;overflow:hidden;border:1px solid #F3E5AB;">
                <tr>
                    <td style="background-color:#FFC629;padding:24px 28px;text-align:left;">
                        <h1 style="margin:0;font-size:22px;line-height:28px;color:#171717;">Your Laundry Booking Is Finalized!</h1>
                        <p style="margin:8px 0 0 0;font-size:14px;line-height:20px;color:#171717;">
                            Your laundry has been received and reviewed by the Store. Your final booking details and payment summary are now ready.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px 28px;">
                        <p style="margin:0 0 16px 0;font-size:15px;">Hello {{ $booking->customer_name ?: 'Customer' }},</p>

                        <table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="background-color:#FFF8E5;border-radius:8px;margin-bottom:20px;font-size:14px;">
                            <tr>
                                <td style="color:#525252;"><strong>Booking Reference:</strong></td>
                                <td align="right"><strong>{{ $booking->reference }}</strong></td>
                            </tr>
                            <tr>
                                <td style="color:#525252;"><strong>Finalized At:</strong></td>
                                <td align="right">{{ optional($booking->store_finalized_at)->format('d M Y, H:i') ?? now()->format('d M Y, H:i') }}</td>
                            </tr>
                            @if($booking->assignedStore)
                            <tr>
                                <td style="color:#525252;"><strong>Assigned Store:</strong></td>
                                <td align="right">{{ $booking->assignedStore->name }}</td>
                            </tr>
                            @endif
                        </table>

                        <h2 style="margin:0 0 10px 0;font-size:16px;color:#171717;">Final Price Summary</h2>
                        <table role="presentation" width="100%" cellpadding="8" cellspacing="0" style="border-collapse:collapse;font-size:14px;margin-bottom:20px;">
                            <tr style="border-bottom:1px solid #E5E7EB;">
                                <td style="color:#525252;">Items Subtotal</td>
                                <td align="right">{{ $summary['formatted']['items_subtotal'] ?? '' }}</td>
                            </tr>
                            @if(($summary['discount_minor'] ?? 0) > 0)
                            <tr style="border-bottom:1px solid #E5E7EB;">
                                <td style="color:#16A34A;">Fresh Go Discount</td>
                                <td align="right" style="color:#16A34A;">-{{ $summary['formatted']['discount'] ?? '' }}</td>
                            </tr>
                            @endif
                            @if(($summary['fees_minor'] ?? 0) > 0)
                            <tr style="border-bottom:1px solid #E5E7EB;">
                                <td style="color:#525252;">Approved Fees</td>
                                <td align="right">{{ $summary['formatted']['fees'] ?? '' }}</td>
                            </tr>
                            @endif
                            <tr style="border-bottom:2px solid #171717;">
                                <td><strong>Final Booking Total</strong></td>
                                <td align="right"><strong>{{ $summary['formatted']['final_total'] ?? '' }}</strong></td>
                            </tr>
                            <tr style="border-bottom:1px solid #E5E7EB;">
                                <td style="color:#525252;">Already Covered (Initial / Wallet / Verified)</td>
                                <td align="right">{{ $summary['formatted']['already_covered'] ?? '' }}</td>
                            </tr>
                            <tr>
                                <td style="font-size:16px;"><strong>Remaining Balance</strong></td>
                                <td align="right" style="font-size:16px;color:{{ ($summary['outstanding_minor'] ?? 0) > 0 ? '#171717' : '#16A34A' }};">
                                    <strong>{{ $summary['formatted']['outstanding'] ?? '' }}</strong>
                                </td>
                            </tr>
                        </table>

                        @if(($summary['outstanding_minor'] ?? 0) > 0)
                            <p style="margin:0 0 18px 0;font-size:14px;color:#525252;">
                                Please settle your remaining balance through your Fresh Go account before your booking can be assigned for final delivery.
                            </p>
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto 20px auto;">
                                <tr>
                                    <td align="center" bgcolor="#FFC629" style="border-radius:8px;">
                                        <a href="{{ $orderUrl }}" style="display:inline-block;padding:12px 24px;font-size:15px;font-weight:bold;color:#171717;text-decoration:none;">
                                            Pay Remaining Balance
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        @else
                            <p style="margin:0 0 18px 0;font-size:14px;color:#16A34A;font-weight:bold;">
                                Fully Paid — No Further Payment Required.
                            </p>
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto 20px auto;">
                                <tr>
                                    <td align="center" bgcolor="#16A34A" style="border-radius:8px;">
                                        <a href="{{ $orderUrl }}" style="display:inline-block;padding:12px 24px;font-size:15px;font-weight:bold;color:#FFFFFF;text-decoration:none;">
                                            View Booking
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        @endif

                        <p style="margin:0;font-size:13px;color:#737373;">
                            Thank you for choosing Fresh Go Laundry &amp; Dry Cleaning.
                        </p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
