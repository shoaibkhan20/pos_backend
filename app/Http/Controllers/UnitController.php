<?php

namespace App\Http\Controllers;

use App\Models\Unit;
use Illuminate\Http\Request;

class UnitController extends Controller
{
    public function index()
    {
        $units = Unit::select('id', 'name', 'abbreviation')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Units fetched successfully',
            'data' => $units,
            'errors' => null,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:units,name',
            'abbreviation' => 'nullable|string|max:50|unique:units,abbreviation',
        ]);

        $unit = Unit::create([
            'name' => $validated['name'],
            'abbreviation' => $validated['abbreviation'] ?? $validated['name'], // fallback to name
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Unit created successfully',
            'data' => $unit,
            'errors' => null,
        ], 201);
    }

    public function show(Unit $unit)
    {
        return response()->json([
            'success' => true,
            'message' => 'Unit details fetched successfully',
            'data' => $unit,
            'errors' => null,
        ]);
    }

    public function update(Request $request, Unit $unit)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:units,name,'.$unit->id,
            'abbreviation' => 'required|string|max:50|unique:units,abbreviation,'.$unit->id,
        ]);

        $unit->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Unit updated successfully',
            'data' => $unit,
            'errors' => null,
        ]);
    }

    public function destroy(Unit $unit)
    {
        $unit->delete();

        return response()->json([
            'success' => true,
            'message' => 'Unit deleted successfully',
            'data' => null,
            'errors' => null,
        ]);
    }
}
