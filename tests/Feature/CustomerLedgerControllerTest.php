<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\CustomerLedgerTransaction;
use App\Models\CustomerType;
use App\Models\Invoice;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerLedgerControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_invoice_ledger_returns_ledger_transactions_in_bank_statement_format()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'mobile' => '1234567890',
            'cnic' => '12345-6789012-3',
            'password' => bcrypt('password'),
        ]);

        $customerType = CustomerType::create([
            'name' => 'Retail',
        ]);

        $customer = Customer::create([
            'name' => 'John Doe',
            'phone' => '0987654321',
            'customer_type_id' => $customerType->id,
        ]);

        $ledger = CustomerLedger::create([
            'customer_id' => $customer->id,
            'balance' => 500,
        ]);

        $sale = Sale::create([
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'total_amount' => 1000,
            'grand_total' => 1000,
            'status' => 'partial',
            'payment_method' => 'cash',
        ]);

        $invoice = Invoice::create([
            'sale_id' => $sale->id,
            'invoice_number' => 'INV-2026-0001',
        ]);

        // Create a debit transaction (e.g., customer owes for a sale)
        $tx1 = CustomerLedgerTransaction::create([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'type' => 'debit',
            'amount' => 1000,
            'balance_after' => 1000,
            'remarks' => 'Sale #1',
        ]);

        // Create a credit transaction (e.g., payment received)
        $payment = SalePayment::create([
            'sale_id' => $sale->id,
            'amount' => 500,
            'payment_method' => 'cash',
            'received_by' => $user->id,
            'payment_date' => now(),
        ]);

        $tx2 = CustomerLedgerTransaction::create([
            'customer_id' => $customer->id,
            'sale_payment_id' => $payment->id,
            'type' => 'credit',
            'amount' => 500,
            'balance_after' => 500,
            'remarks' => 'Cash received',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson("/api/customers/{$customer->id}/invoice-ledger");

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'message',
            'data' => [
                'id',
                'name',
                'balance',
                'ledger_transactions' => [
                    '*' => [
                        'date',
                        'description',
                        'refnumber_or_id',
                        'debit',
                        'credit',
                        'balance',
                    ]
                ]
            ]
        ]);

        $data = $response->json('data.ledger_transactions');
        $this->assertCount(2, $data);

        // Assert chronological order (tx1 then tx2)
        $this->assertEquals('Sale #1', $data[0]['description']);
        $this->assertEquals('INV-2026-0001', $data[0]['refnumber_or_id']);
        $this->assertEquals(1000.0, $data[0]['debit']);
        $this->assertEquals(0.0, $data[0]['credit']);
        $this->assertEquals(1000.0, $data[0]['balance']);

        $this->assertEquals('Cash received', $data[1]['description']);
        $this->assertEquals((string) $payment->id, $data[1]['refnumber_or_id']);
        $this->assertEquals(0.0, $data[1]['debit']);
        $this->assertEquals(500.0, $data[1]['credit']);
        $this->assertEquals(500.0, $data[1]['balance']);
    }
}
