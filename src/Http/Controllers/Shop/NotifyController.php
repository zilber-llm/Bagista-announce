<?php

namespace Norea\Announce\Http\Controllers\Shop;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Collects "notify me when released" subscriptions for coming-soon products.
 */
class NotifyController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'email'      => 'required|email|max:255',
        ]);

        $email = mb_strtolower(trim($data['email']));

        $exists = DB::table('announce_subscribers')
            ->where('product_id', $data['product_id'])
            ->where('email', $email)
            ->exists();

        if (! $exists) {
            DB::table('announce_subscribers')->insert([
                'product_id' => $data['product_id'],
                'email'      => $email,
                'locale'     => app()->getLocale(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return response()->json(['success' => true]);
    }
}
