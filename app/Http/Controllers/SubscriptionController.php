<?php

namespace App\Http\Controllers;

use App\Support\Entitlements;
use Illuminate\Http\Request;

/** The organisation's own view: which plan, until when, and how much of each limit is used. */
class SubscriptionController extends Controller
{
    public function show(Request $request)
    {
        $org = $request->user()->currentOrganizationId();
        $rows = collect(config('erp.entitlements'))->map(fn ($def, $key) => [
            'label' => $def[0], 'type' => $def[1],
            'enabled' => $def[1] === 'bool' ? Entitlements::can($org, $key) : null,
            'limit' => $def[1] === 'limit' ? Entitlements::limit($org, $key) : null,
            'used' => $def[1] === 'limit' ? Entitlements::used($org, $key) : null,
        ]);

        return view('admin.subscription', ['subscription' => Entitlements::subscription($org), 'rows' => $rows]);
    }
}
