<?php

namespace App\Http\Controllers\Products;
use App\Http\Controllers\Controller;

use App\Models\Unit;
use Illuminate\Http\Request;

class UnitController extends Controller
{
    // 🧩 List all units
    public function index()
    {
        $units = Unit::select('id', 'name', 'abbreviation')
            ->orderBy('id','asc')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Units fetched successfully.',
            'data' => $units->map(fn ($unit) => $this->formatUnit($unit)),
            'errors' => null,
        ]);
    }

    // 🧩 Store a new unit
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:units,name',
            'abbreviation' => 'nullable|string|max:50|unique:units,abbreviation',
        ]);

        $unit = Unit::create([
            'name' => $validated['name'],
            'abbreviation' => $validated['abbreviation'] ?? $validated['name'], // fallback
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Unit created successfully.',
            'data' => $this->formatUnit($unit),
            'errors' => null,
        ], 201);
    }

    // 🧩 Show single unit
    public function show(Unit $unit)
    {
        return response()->json([
            'success' => true,
            'message' => 'Unit details fetched successfully.',
            'data' => $this->formatUnit($unit),
            'errors' => null,
        ]);
    }

    // 🧩 Update unit
    public function update(Request $request, Unit $unit)
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255|unique:units,name,'.$unit->id,
            'abbreviation' => 'sometimes|string|max:50|unique:units,abbreviation,'.$unit->id,
        ]);

        $unit->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Unit updated successfully.',
            'data' => $this->formatUnit($unit),
            'errors' => null,
        ]);
    }

    // 🧩 Delete unit
    public function destroy(Unit $unit)
    {
        // 🔹 Check if this unit is used in products
        $isUsedInProducts = $unit->products()->exists();

        // 🔹 Check if this unit is used in unit conversions (as from_unit or to_unit)
        $isUsedInConversions = \App\Models\UnitConversion::where('from_unit_id', $unit->id)
            ->orWhere('to_unit_id', $unit->id)
            ->exists();

        // 🔹 If used anywhere, block deletion
        if ($isUsedInProducts || $isUsedInConversions) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete this unit because it is already in use by products or conversions.',
                'data' => null,
                'errors' => null,
            ], 400);
        }

        // 🔹 Safe to delete
        $unit->delete();

        return response()->json([
            'success' => true,
            'message' => 'Unit deleted successfully.',
            'data' => null,
            'errors' => null,
        ]);
    }

    // 🧩 Helper: Format unit (removes timestamps)
    private function formatUnit($unit)
    {
        return [
            'id' => $unit->id,
            'name' => $unit->name,
            'abbreviation' => $unit->abbreviation,
        ];
    }
}
