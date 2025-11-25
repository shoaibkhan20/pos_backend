<?php

namespace App\Http\Controllers\Settings;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class SettingController extends Controller
{
    // Return all settings as key-value pairs
    public function index()
    {
        // Fetch all settings as key => value
        $settings = Setting::all()->pluck('value', 'key');

        // Define which keys should be returned as full URLs
        $fileKeys = ['logo'];
        foreach ($fileKeys as $key) {
            if (isset($settings[$key]) && $settings[$key]) {
                $settings[$key] = asset('storage/'.$settings[$key]);
            }
        }

        return response()->json([
            'success' => true,
            'data' => $settings,
        ]);
    }

    // Save/Update text settings
    public function save(Request $request)
    {
        foreach ($request->all() as $key => $value) {
            // Handle file uploads seamlessly
            if ($value instanceof UploadedFile) {
                $path = $value->store('settings', 'public');
                Setting::updateOrCreate(
                    ['key' => $key],
                    ['value' => $path]
                );
            } else {
                // Normal text values
                Setting::updateOrCreate(
                    ['key' => $key],
                    ['value' => $value]
                );
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Settings saved successfully',
        ]);
    }

    // Upload logo, QR, or other images
    public function upload(Request $request)
    {
        $request->validate([
            'key' => 'required',
            'file' => 'required|file|mimes:png,jpg,jpeg,svg',
        ]);

        $path = $request->file('file')->store('settings', 'public');

        Setting::updateOrCreate(
            ['key' => $request->key],
            ['value' => $path]
        );

        return response()->json([
            'success' => true,
            'message' => 'File uploaded successfully',
            'path' => $path,
        ]);
    }
}
