<?php

namespace App\Http\Controllers;

use App\Exceptions\NotAllowed;
use App\Exceptions\StoreRejected;
use App\Models\RefundProposal;
use App\Services\RefundDesk;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RefundController extends Controller
{
    public function __construct(private RefundDesk $refunds) {}

    public function approve(Request $request, RefundProposal $refund): RedirectResponse
    {
        try {
            $this->refunds->approve($refund, $request->user());
        } catch (NotAllowed|StoreRejected $e) {
            return back()->with('error', $e->getMessage());
        } catch (ConnectionException|RequestException $e) {
            report($e);

            return back()->with('error', 'The store did not respond, so nothing was refunded. Try again in a minute.');
        }

        return back()->with('status', 'Refund approved. The customer gets an email once the store confirms it.');
    }

    public function decline(Request $request, RefundProposal $refund): RedirectResponse
    {
        try {
            $this->refunds->decline($refund, $request->user());
        } catch (NotAllowed $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Refund declined. Write to the customer to explain.');
    }

    public function retry(RefundProposal $refund): RedirectResponse
    {
        try {
            $this->refunds->retry($refund);
        } catch (NotAllowed $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Trying the refund again.');
    }
}
