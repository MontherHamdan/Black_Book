<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Order;
use App\Support\CustomerPhone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LinkCustomerOrders extends Command
{
    protected $signature = 'customers:link-orders {--apply : Create customers and link existing orders}';

    protected $description = 'Preview or apply customer links for historical orders using normalized phone numbers';

    public function handle(): int
    {
        $eligible = 0;
        $skipped = 0;
        Order::withTrashed()->whereNull('customer_id')->chunkById(200, function ($orders) use (&$eligible, &$skipped) {
            foreach ($orders as $order) {
                try {
                    $phone = CustomerPhone::normalize($order->user_phone_number ?? '');
                } catch (ValidationException $e) {
                    $skipped++;

                    continue;
                }
                $eligible++;
                if (! $this->option('apply')) {
                    continue;
                }
                DB::transaction(function () use ($order, $phone) {
                    $locked = Order::withTrashed()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                    if ($locked->customer_id !== null) {
                        return;
                    }
                    $customer = Customer::firstOrCreate(['phone' => $phone], [
                        'name' => $locked->username_ar ?: ($locked->username_en ?: 'عميل'),
                        'password' => Hash::make($phone),
                    ]);
                    // No order recalculation or account password reset during migration.
                    DB::table('orders')->where('id', $locked->id)->update(['customer_id' => $customer->id]);
                });
            }
        });
        $this->info(($this->option('apply') ? 'Linked' : 'Eligible').": {$eligible}; skipped invalid phones: {$skipped}");
        if (! $this->option('apply')) {
            $this->info('Preview only. Run with --apply to save these links.');
        }

        return self::SUCCESS;
    }
}
