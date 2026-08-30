<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class SettingController extends Controller
{
    /**
     * Return all settings as key => value pairs.
     */
    public function index()
    {
        $settings = Setting::all()->pluck('value', 'key')->toArray();

        foreach ($settings as $key => $value) {
            // If the setting contains a stored file path
            if (
                is_string($value) &&
                str_starts_with($value, 'settings/')
            ) {
                $settings[$key] = asset('storage/' . $value);
            }
        }

        return response()->json([
            'success' => true,
            'data' => $settings,
        ]);
    }

    /**
     * Save text settings and uploaded files.
     *
     * Supports:
     * - shop_name
     * - shop_address
     * - terms
     * - qrcode
     * - logo
     * - any other uploaded file field
     */
    public function save(Request $request)
    {
        /*
        |--------------------------------------------------------------------------
        | Text settings
        |--------------------------------------------------------------------------
        */

        $validated = $request->validate([
            'shop_name' => 'sometimes|nullable|string|max:255',
            'shop_address' => 'sometimes|nullable|string|max:500',
            'terms' => 'sometimes|nullable|string',
            'qrcode' => 'sometimes|nullable|url',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Save text settings
        |--------------------------------------------------------------------------
        */

        foreach ($validated as $key => $value) {
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => $value]
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Handle ALL uploaded files dynamically
        |--------------------------------------------------------------------------
        |
        | Example Flutter request:
        |
        | shop_name = HBK
        | shop_address = Ring Road Peshawar
        | logo = MultipartFile(...)
        |
        | Or:
        |
        | banner = MultipartFile(...)
        | qr_image = MultipartFile(...)
        |
        */

        $uploadedFiles = [];

        foreach ($request->allFiles() as $key => $file) {

            if (!$file instanceof UploadedFile || !$file->isValid()) {
                continue;
            }

            // Validate uploaded file manually.
            $extension = strtolower(
                $file->getClientOriginalExtension()
            );

            $allowedExtensions = [
                'jpg',
                'jpeg',
                'png',
                'webp',
                'svg',
            ];

            if (!in_array($extension, $allowedExtensions)) {
                return response()->json([
                    'success' => false,
                    'message' => "Invalid file type for {$key}.",
                    'allowed' => $allowedExtensions,
                ], 422);
            }

            // Maximum 2 MB.
            if ($file->getSize() > 2 * 1024 * 1024) {
                return response()->json([
                    'success' => false,
                    'message' => "The {$key} file must not be larger than 2MB.",
                ], 422);
            }

            /*
             * Delete old file if it exists.
             */
            $oldSetting = Setting::where('key', $key)->first();

            if ($oldSetting && $oldSetting->value) {
                $oldPath = $oldSetting->value;

                if (
                    str_starts_with($oldPath, 'settings/') &&
                    Storage::disk('public')->exists($oldPath)
                ) {
                    Storage::disk('public')->delete($oldPath);
                }
            }

            /*
             * Store new file.
             */
            $path = $file->store('settings', 'public');

            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => $path]
            );

            $uploadedFiles[$key] = asset('storage/' . $path);
        }

        return response()->json([
            'success' => true,
            'message' => 'Settings saved successfully',
            'data' => array_merge(
                $validated,
                $uploadedFiles
            ),
        ]);
    }

    /**
     * Upload a file for any setting key.
     *
     * Request:
     *
     * key      = logo
     * fileimage = actual image file
     *
     * Or:
     *
     * key      = banner
     * fileimage = actual image file
     */
    public function upload(Request $request)
    {
        // Get all uploaded files
        $files = $request->allFiles();

        if (empty($files)) {
            return response()->json([
                'success' => false,
                'message' => 'No file was uploaded.',
            ], 422);
        }

        $uploaded = [];

        foreach ($files as $key => $file) {

            if (!$file instanceof UploadedFile || !$file->isValid()) {
                continue;
            }

            // Allowed extensions
            $extension = strtolower(
                $file->getClientOriginalExtension()
            );

            $allowedExtensions = [
                'jpg',
                'jpeg',
                'png',
                'webp',
                'svg',
            ];

            if (!in_array($extension, $allowedExtensions)) {
                return response()->json([
                    'success' => false,
                    'message' => "Invalid file type for {$key}.",
                    'allowed' => $allowedExtensions,
                ], 422);
            }

            // Delete old file if this setting already exists
            $oldSetting = Setting::where('key', $key)->first();

            if ($oldSetting && $oldSetting->value) {
                $oldPath = $oldSetting->value;

                if (
                    str_starts_with($oldPath, 'settings/') &&
                    Storage::disk('public')->exists($oldPath)
                ) {
                    Storage::disk('public')->delete($oldPath);
                }
            }

            // Store new file
            $path = $file->store('settings', 'public');

            // Save using multipart field name as setting key
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => $path]
            );

            $uploaded[$key] = asset('storage/' . $path);
        }

        return response()->json([
            'success' => true,
            'message' => 'Files uploaded successfully',
            'data' => $uploaded,
        ]);
    }

    /**
     * Delete all settings.
     */
    public function destroy()
    {
        /*
         * Delete uploaded setting files first.
         */
        $settings = Setting::all();

        foreach ($settings as $setting) {
            if (
                $setting->value &&
                str_starts_with($setting->value, 'settings/') &&
                Storage::disk('public')->exists($setting->value)
            ) {
                Storage::disk('public')->delete($setting->value);
            }
        }

        Setting::truncate();

        return response()->json([
            'success' => true,
            'message' => 'All settings deleted successfully',
        ]);
    }

    /**
     * Determine whether a stored setting value is a file path.
     */
    private function isFileSetting($value)
    {
        if (!$value || !is_string($value)) {
            return false;
        }

        return str_starts_with($value, 'settings/');
    }
}