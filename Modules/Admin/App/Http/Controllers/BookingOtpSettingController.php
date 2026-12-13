<?php

namespace Modules\Admin\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Modules\Admin\Models\Setting;

class BookingOtpSettingController extends Controller
{
    public const SETTING_KEY = 'booking_finalization_otp_enabled';
    public const SETTING_UPDATED_BY = 'booking_finalization_otp_updated_by';
    public const SETTING_UPDATED_AT = 'booking_finalization_otp_updated_at';

    public static function isOtpRequired(): bool
    {
        return (string) Setting::get(self::SETTING_KEY, '1') === '1';
    }

    public function index(): View
    {
        return view('admin::settings.booking-otp', [
            'enabled' => self::isOtpRequired(),
            'updatedBy' => Setting::get(self::SETTING_UPDATED_BY),
            'updatedAt' => Setting::get(self::SETTING_UPDATED_AT),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $enabled = (bool) $validated['enabled'];
        $adminName = Auth::guard('admin')->user()?->name ?? 'Admin';
        $now = now()->format('d M Y, H:i');

        Setting::set(self::SETTING_KEY, $enabled ? '1' : '0');
        Setting::set(self::SETTING_UPDATED_BY, $adminName);
        Setting::set(self::SETTING_UPDATED_AT, $now);

        return response()->json([
            'success' => true,
            'message' => 'Booking OTP settings updated successfully.',
            'enabled' => $enabled,
            'updated_by' => $adminName,
            'updated_at' => $now,
        ]);
    }
}
