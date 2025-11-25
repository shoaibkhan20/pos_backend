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
        $attributes = VariantAttribute::select('id', 'name', 'display_order')
            ->orderBy('id','asc')
            ->get()
            ->map(function ($attribute) {
                return $this->getAttributeData($attribute->id);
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
    public function update(Request $request, $id)
    {
        $attribute = VariantAttribute::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255|unique:variant_attributes,name,'.$id,
            'display_order' => 'nullable|integer',
            'values' => 'nullable|array',
            'values.*' => 'string|max:255', // simple string array
        ]);

        // 🔹 Update attribute
        $attribute->update([
            'name' => $validated['name'] ?? $attribute->name,
            'display_order' => $validated['display_order'] ?? $attribute->display_order,
        ]);

        // 🔹 Handle values update (replace existing set)
        if (isset($validated['values'])) {
            // Delete old values and reinsert new ones
            $attribute->values()->delete();
            foreach ($validated['values'] as $order => $value) {
                $attribute->values()->create([
                    'value' => $value,
                    'display_order' => $order + 1,
                ]);
            }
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
