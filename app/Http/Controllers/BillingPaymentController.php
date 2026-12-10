<?php

namespace App\Http\Controllers;

use App\Models\BillingInvoice;
use App\Models\BillingPaymentClaim;
use App\Models\BillingPaymentIntent;
use App\Models\Branch;
use App\Services\Billing\PlatformPaymentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tenant payment paths for platform invoices: online checkout through
 * Paystack/Flutterwave, and a bank-transfer claim a platform billing manager
 * confirms.
 */
class BillingPaymentController extends Controller
{
    public function checkout(Request $request, BillingInvoice $invoice, PlatformPaymentService $payments): Response
    {
        $this->authorizeInvoice($request, $invoice);

        $data = $request->validate([
            'provider' => ['required', 'string', 'in:paystack,flutterwave'],
        ]);

        $user = $request->user();
        abort_unless($user !== null, 401);

        try {
            $intent = $payments->initialize($invoice, $data['provider'], (string) $user->email);
        } catch (DomainException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        } catch (RuntimeException) {
            return back()->withErrors(['payment' => 'The payment provider is unavailable right now. Try a bank transfer instead.']);
        }

        abort_if($intent->checkout_url === null, 500);

        return Inertia::location($intent->checkout_url);
    }

    public function callback(Request $request, PlatformPaymentService $payments): RedirectResponse
    {
        $reference = $request->query('reference')
            ?? $request->query('trxref')
            ?? $request->query('tx_ref');

        if (! is_string($reference) || $reference === '') {
            return redirect()->route('billing.index')->withErrors(['payment' => 'The payment could not be identified.']);
        }

        $intent = BillingPaymentIntent::query()->where('reference', $reference)->first();

        $branch = $this->branch($request);

        if ($intent === null || $intent->branch_id !== $branch->id) {
            abort(404);
        }

        try {
            $payments->confirmFromCallback($intent);
        } catch (DomainException $exception) {
            return redirect()->route('billing.index')->withErrors(['payment' => $exception->getMessage()]);
        } catch (RuntimeException) {
            return redirect()->route('billing.index')->withErrors(['payment' => 'We could not verify the payment yet. It will appear once confirmed.']);
        }

        return redirect()->route('billing.index')->with('success', 'Payment received. Thank you.');
    }

    public function claim(Request $request, BillingInvoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);

        $user = $request->user();
        abort_unless($user !== null, 401);

        $data = $request->validate([
            'reference' => ['required', 'string', 'max:120'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if ($invoice->status !== BillingInvoice::STATUS_ISSUED) {
            return back()->withErrors(['payment' => 'This invoice does not need a payment.']);
        }

        if ((int) $data['amount_minor'] !== $invoice->total_minor) {
            return back()->withErrors(['payment' => 'The amount must match the invoice total exactly.']);
        }

        $branch = $this->branch($request);

        $created = DB::transaction(function () use ($invoice, $branch, $user, $data): bool {
            $exists = BillingPaymentClaim::query()
                ->where('billing_invoice_id', $invoice->id)
                ->where('status', BillingPaymentClaim::STATUS_PENDING)
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                return false;
            }

            BillingPaymentClaim::create([
                'tenant_id' => $invoice->tenant_id,
                'branch_id' => $branch->id,
                'billing_invoice_id' => $invoice->id,
                'reference' => $data['reference'],
                'amount_minor' => (int) $data['amount_minor'],
                'currency' => $invoice->currency,
                'paid_on' => $data['paid_on'],
                'status' => BillingPaymentClaim::STATUS_PENDING,
                'note' => $data['note'] ?? null,
                'submitted_by' => $user->id,
            ]);

            return true;
        });

        if (! $created) {
            return back()->withErrors(['payment' => 'A transfer claim is already awaiting confirmation.']);
        }

        return back()->with('success', 'Transfer submitted. We will confirm it and mark the invoice paid.');
    }

    private function authorizeInvoice(Request $request, BillingInvoice $invoice): void
    {
        $branch = $this->branch($request);

        abort_unless($invoice->branch_id === $branch->id, 404);
    }

    private function branch(Request $request): Branch
    {
        $branch = $request->input('_branch');

        abort_unless($branch instanceof Branch, 404);

        return $branch;
    }
}
