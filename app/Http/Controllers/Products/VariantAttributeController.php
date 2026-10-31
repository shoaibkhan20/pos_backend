<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\VariantAttribute;
use App\Models\VariantValue;
use Illuminate\Http\Request;

class VariantAttributeController extends Controller
{
    // 🔹 List all attributes with their values
    public function index()
    {
        $attributes = VariantAttribute::with('values:id,attribute_id,value')->select('id', 'name', 'display_order')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function ($attribute) {
                return $this->formatAttribute($attribute);
            });

        return response()->json([
            'success' => true,
            'message' => 'Variant attributes retrieved successfully.',
            'data' => $attributes,
            'errors' => null,
        ]);
    }

    // 🔹 Store a new attribute with values
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:variant_attributes,name',
            'display_order' => 'nullable|integer',
            'values' => 'nullable|array',
            'values.*' => 'string|max:255',
        ]);

        $attribute = VariantAttribute::create([
            'name' => $validated['name'],
            'display_order' => $validated['display_order'] ?? 0,
        ]);

        if (! empty($validated['values'])) {
            foreach ($validated['values'] as $order => $value) {
                $attribute->values()->create([
                    'value' => $value,
                    'display_order' => $order + 1,
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Variant attribute created successfully.',
            'data' => $this->getAttributeData($attribute->id),
            'errors' => null,
        ], 201);
    }

    // 🔹 Now your show() can also reuse that helper
    public function show($id)
    {
        return response()->json([
            'success' => true,
            'message' => 'Variant Fetched Successfully',
            'data' => $this->getAttributeData($id),
            'errors' => null,
        ]);
    }

    // 🔹 Update attribute and its values
    // public function update(Request $request, $id)
    // {
    //     $attribute = VariantAttribute::findOrFail($id);

    //     $validated = $request->validate([
    //         'name' => 'sometimes|required|string|max:255|unique:variant_attributes,name,'.$id,
    //         'display_order' => 'nullable|integer',
    //         'values' => 'nullable|array',
    //         'values.*' => 'string|max:255', // simple string array
    //     ]);

    //     // 🔹 Update attribute
    //     $attribute->update([
    //         'name' => $validated['name'] ?? $attribute->name,
    //         'display_order' => $validated['display_order'] ?? $attribute->display_order,
    //     ]);

    //     // 🔹 Handle values update (replace existing set)
    //     if (isset($validated['values'])) {
    //         // Delete old values and reinsert new ones
    //         $attribute->values()->delete();
    //         foreach ($validated['values'] as $order => $value) {
    //             $attribute->values()->create([
    //                 'value' => $value,
    //                 'display_order' => $order + 1,
    //             ]);
    //         }
    //     }

    //     return response()->json([
    //         'success' => true,
    //         'message' => 'Variant attribute updated successfully.',
    //         'data' => $this->getAttributeData($attribute->id),
    //         'errors' => null,
    //     ]);
    // }

    public function update(Request $request, $id)
    {
        $attribute = VariantAttribute::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255|unique:variant_attributes,name,'.$id,
            'display_order' => 'nullable|integer',
            'values' => 'nullable|array',
            'values.*' => 'required|string|max:255',
        ]);

        \DB::beginTransaction();

        try {
            // Update base fields
            $attribute->update([
                'name' => $validated['name'] ?? $attribute->name,
                'display_order' => $validated['display_order'] ?? $attribute->display_order,
            ]);

            if (isset($validated['values'])) {

                // Normalize incoming values
                $incomingValues = collect($validated['values'])
                    ->map(fn ($v) => trim($v))
                    ->values();

                // Get existing values (active only — no soft deletes)
                $existing = $attribute->values()->get()
                    ->keyBy(fn ($v) => trim($v->value));

                $matchedKeys = [];
                foreach ($incomingValues as $order => $valueText) {
                    if ($existing->has($valueText)) {
                        // Update existing value order
                        $existing[$valueText]->update([
                            'display_order' => $order + 1,
                        ]);
                        $matchedKeys[] = $valueText;
                    } else {
                        // Create new value
                        $attribute->values()->create([
                            'value' => $valueText,
                            'display_order' => $order + 1,
                        ]);
                        $matchedKeys[] = $valueText;
                    }
                }
                // Refresh values and detect which existing values were NOT passed in the request
                $toDelete = $attribute->values()
                    ->get()
                    ->filter(fn ($v) => ! in_array(trim($v->value), $matchedKeys));
                foreach ($toDelete as $value) {
                    // Check if this value is used anywhere
                    $isUsed = $value->variants()->exists();
                    if ($isUsed) {
                        \DB::rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => "You cannot delete '{$value->value}' because it is already in use by a product.",
                            'errors' => [
                                'value_in_use' => $value->value,
                            ],
                        ], 422);
                    }

                    // Safe delete
                    $value->delete();
                }
            }

            \DB::commit();

        } catch (\Throwable $e) {
            \DB::rollBack();
            throw $e;
        }

        return response()->json([
            'success' => true,
            'message' => 'Variant attribute updated successfully.',
            'data' => $this->getAttributeData($attribute->id),
            'errors' => null,
        ]);
    }

    // 🔹 Delete attribute and its values
    public function destroy($id)
    {
        $attribute = VariantAttribute::with('values.variants')->findOrFail($id);
        // 🔹 Check if any value of this attribute is used
        $isUsed = $attribute->values->contains(function ($value) {
            return $value->variants->isNotEmpty();
        });
        if ($isUsed) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete this variant attribute because it is already used in one or more product variants.',
                'data' => null,
                'errors' => null,
            ], 400);
        }
        // 🔹 Safe to delete
        $attribute->values()->delete();
        $attribute->delete();

        return response()->json([
            'success' => true,
            'message' => 'Variant attribute deleted successfully.',
            'data' => null,
            'errors' => null,
        ]);
    }

    public function destroyValue($id)
    {
        $value = VariantValue::with('variants')->findOrFail($id);
        // 🔹 Check if this value is being used in product variants
        if ($value->variants->isNotEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete this variant value because it is already used in one or more product variants.',
                'data' => null,
                'errors' => null,
            ], 400);
        }

        $value->delete();

        return response()->json([
            'success' => true,
            'message' => 'Variant value deleted successfully.',
            'data' => null,
            'errors' => null,
        ]);
    }

    // 🔹 Reusable data builder for show/store responses
    private function getAttributeData($id)
    {
        $attribute = VariantAttribute::with(['values:id,attribute_id,value'])
            ->select('id', 'name')
            ->findOrFail($id);

        return $this->formatAttribute($attribute);
    }

    private function formatAttribute(VariantAttribute $attribute): array
    {
        return [
            'id' => $attribute->id,
            'name' => $attribute->name,
            'values' => $attribute->values->map(function ($value) {
                return [
                    'id' => $value->id,
                    'value' => $value->value,
                ];
            }),
        ];
    }
}
