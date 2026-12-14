<?php

namespace Modules\Admin\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Modules\Admin\Models\Setting;
use Modules\Admin\Models\Store;

class DeliveryPersonNavigationSettingController extends Controller
{
    public const MODE_DISABLED = 'disabled';
    public const MODE_EXTERNAL = 'external';
    public const MODE_INTERNAL = 'internal';
    public const MODE_BOTH = 'both';

    public function index(): View
    {
        $mode = (string) (Setting::where('key', 'delivery_person_navigation_mode')->value('value') ?? self::MODE_EXTERNAL);
        if (! in_array($mode, [self::MODE_DISABLED, self::MODE_EXTERNAL, self::MODE_INTERNAL, self::MODE_BOTH], true)) {
            $mode = self::MODE_EXTERNAL;
        }

        $storesTotal = Store::count();
        $storesWithCoords = \Illuminate\Support\Facades\Schema::hasColumn('stores', 'latitude')
            ? Store::whereNotNull('latitude')->whereNotNull('longitude')->count()
            : 0;

        $health = [
            'google_maps' => 'Available',
            'leaflet_library' => 'Configured (Leaflet 1.9)',
            'tile_provider' => 'OpenStreetMap Tiles',
            'routing_provider' => config('services.osrm.url', 'https://router.project-osrm.org'),
            'store_coordinates' => "{$storesWithCoords} / {$storesTotal} stores have coordinates",
            'gps_support' => 'Browser-dependent (HTTPS / localhost)',
        ];

        return view('admin::settings.dp-navigation', [
            'mode' => $mode,
            'updatedAt' => Setting::where('key', 'delivery_person_navigation_updated_at')->value('value'),
            'updatedBy' => Setting::where('key', 'delivery_person_navigation_updated_by')->value('value'),
            'health' => $health,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'in:disabled,external,internal,both'],
        ]);

        $admin = Auth::guard('admin')->user();
        $now = now()->format('d M Y, H:i');

        Setting::updateOrCreate(['key' => 'delivery_person_navigation_mode'], ['value' => $validated['mode']]);
        Setting::updateOrCreate(['key' => 'delivery_person_navigation_updated_at'], ['value' => $now]);
        Setting::updateOrCreate(['key' => 'delivery_person_navigation_updated_by'], ['value' => $admin?->name ?? 'Admin']);

        return response()->json([
            'status' => 'ok',
            'message' => 'Delivery Person navigation settings saved successfully.',
            'mode' => $validated['mode'],
            'updated_at' => $now,
            'updated_by' => $admin?->name ?? 'Admin',
        ]);
    }
}
