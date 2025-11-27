<?php

namespace App\Http\Controllers\Settings;
use App\Http\Controllers\Controller;
use App\Models\PaymentOption;
use Illuminate\Http\Request;

class PaymentOptionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $paymentOptions = PaymentOption::orderBy('id', 'asc')->get()->makeHidden(['created_at', 'updated_at']);

        return response()->json([
            'success' => true,
            'message' => 'Payment options fetched successfully',
            'data' => $paymentOptions,
            'errors' => null,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'shortcode' => 'nullable|string|max:50',
            'payment_type' => 'required|string|max:50',
            'account_number' => 'nullable|string|max:255,',
        ]);

        $option = PaymentOption::create($request->all());

        return response()->json([
            'success' => true,
            'message' => 'payment options created successfully',
            'data' => $option,
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(PaymentOption $paymentOption)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(PaymentOption $paymentOption)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'shortcode' => 'sometimes|nullable|string|max:50',
            'payment_type' => 'sometimes|required|string|max:50',
            'account_number' => 'sometimes|nullable|string|max:255',
            'is_active' => 'sometimes|boolean',
        ]);

        $option = PaymentOption::findOrFail($id);
        $option->update($request->all());

        return response()->json([
            'success' => true,
            'message' => 'payment options updated successfully',
            'data' => $option,
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        PaymentOption::findOrFail($id)->delete();

        return response()->json([
            'success' => true,
            'message' => 'Payment option removed successfully',
        ]);
    }
}
