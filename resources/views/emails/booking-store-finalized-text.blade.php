Your Laundry Booking Is Finalized!

Hello {{ $booking->customer_name ?: 'Customer' }},

Your laundry has been received and reviewed by the Store. Your final booking details and payment summary are now ready.

Booking Reference: {{ $booking->reference }}
Finalized At: {{ optional($booking->store_finalized_at)->format('d M Y, H:i') ?? now()->format('d M Y, H:i') }}

Final Booking Total: {{ $summary['formatted']['final_total'] ?? '' }}
Already Covered: {{ $summary['formatted']['already_covered'] ?? '' }}
Remaining Balance: {{ $summary['formatted']['outstanding'] ?? '' }}

@if(($summary['outstanding_minor'] ?? 0) > 0)
Please settle your remaining balance before your booking can be assigned for final delivery:
{{ $orderUrl }}
@else
Fully Paid — No Further Payment Required.
View your booking: {{ $orderUrl }}
@endif

Thank you for choosing Fresh Go Laundry & Dry Cleaning.
