<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class CurrencyController extends Controller
{
    /**
     * Display all currencies.
     */
    public function index()
    {
        $currencies = Currency::select('id', 'code', 'name', 'symbol', 'is_active', 'created_at')
            ->orderBy('name', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Currencies fetched successfully.',
            'data' => $currencies,
            'error' => null,
        ]);
    }

    public function dropdown()
    {
        $currencies = Currency::select('id', 'code', 'name', 'symbol')->get();

        return response()->json([
            'success' => true,
            'message' => 'Currencies fetched successfully.',
            'data' => $currencies,
            'error' => null,
        ]);
    }

    /**
     * Store a newly created currency.
     */
    public function store(Request $request)
    {
        $request->validate([
            'code' => 'required|string|size:3|unique:currencies,code',
            'name' => 'required|string|max:255',
            'symbol' => 'required|string|max:10',
            'is_active' => 'nullable|boolean',
        ]);

        $currency = Currency::create($request->only('code', 'name', 'symbol', 'is_active'));

        return response()->json([
            'success' => true,
            'message' => 'Currency created successfully.',
            'data' => $currency,
            'error' => null,
        ], 201);
    }

    /**
     * Display a specific currency.
     */
    public function show($id)
    {
        $currency = Currency::find($id);

        if (! $currency) {
            return response()->json([
                'success' => false,
                'message' => 'Currency not found.',
                'data' => null,
                'error' => [],
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Currency fetched successfully.',
            'data' => $currency,
            'error' => null,
        ]);
    }

    /**
     * Update a currency.
     */
    public function update(Request $request, $id)
    {
        $currency = Currency::find($id);

        if (! $currency) {
            return response()->json([
                'success' => false,
                'message' => 'Currency not found.',
                'data' => null,
                'error' => [],
            ], 404);
        }

        $request->validate([
            'code' => 'sometimes|required|string|size:3|unique:currencies,code,'.$currency->id,
            'name' => 'sometimes|required|string|max:255',
            'symbol' => 'sometimes|required|string|max:10',
            'is_active' => 'nullable|boolean',
        ]);

        $currency->update($request->only('code', 'name', 'symbol', 'is_active'));

        return response()->json([
            'success' => true,
            'message' => 'Currency updated successfully.',
            'data' => $currency,
            'error' => null,
        ]);
    }

    /**
     * Remove a currency.
     */
    public function destroy($id)
    {
        $currency = Currency::find($id);

        if (! $currency) {
            return response()->json([
                'success' => false,
                'message' => 'Currency not found.',
                'data' => null,
                'errors' => [
                    'NotFound' => 'No currency exists with the provided ID.',
                ],
            ], 404);
        }

        if ($currency->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete this currency.',
                'data' => null,
                'errors' => [
                    'Delete' => 'This currency is currently active. Set another currency as active before deleting it.',
                ],
            ], 400);
        }

        $currency->delete();

        return response()->json([
            'success' => true,
            'message' => 'Currency deleted successfully.',
            'data' => null,
            'errors' => null,
        ], 200);
    }

    /**
     * Get the currently active currency.
     */
    public function activeCurrency()
    {
        $currency = Currency::active();

        if (! $currency) {
            return response()->json([
                'success' => false,
                'message' => 'No active currency set.',
                'data' => null,
                'error' => [],
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Active currency fetched successfully.',
            'data' => $currency,
            'error' => null,
        ]);
    }

    /**
     * Set a currency as active.
     */
    public function activate($id)
    {
        $currency = Currency::find($id);

        if (! $currency) {
            return response()->json([
                'success' => false,
                'message' => 'Currency not found.',
                'data' => null,
                'error' => [],
            ], 404);
        }

        $currency->update(['is_active' => true]);

        return response()->json([
            'success' => true,
            'message' => 'Currency activated successfully.',
            'data' => $currency->fresh(),
            'error' => null,
        ]);
    }
}