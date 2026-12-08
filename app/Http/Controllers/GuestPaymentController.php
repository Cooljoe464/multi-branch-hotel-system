<?php

namespace App\Http\Controllers;

use App\Models\Folio;
use App\Models\Reservation;
use App\Services\GuestPortalLink;
use App\Services\PaymentService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GuestPaymentController extends Controller
{
    public function initiate(Request $request, string $confirmationNumber): Response
    {
        $request->validate([
            'amount' => 'required|integer|min:1',
        ]);

        $reservation = Reservation::where('confirmation_number', $confirmationNumber)
            ->where('status', 'checked_in')
            ->with('branch')
            ->firstOrFail();

        $folio = Folio::whereHas('reservation', fn ($q) => $q->where('confirmation_number', $confirmationNumber))
            ->where('status', 'open')
            ->firstOrFail();

        $amount = $request->integer('amount');
        $balance = (int) $folio->outstanding_balance;

        abort_if($balance <= 0, 422, 'There is no outstanding balance on this folio.');

        if ($amount > $balance) {
            $amount = $balance;
        }

        abort_if($amount < 1, 422, 'The payment amount must be at least one unit.');

        $guestEmail = $reservation->guest_email ?? 'guest@hotel.com';

        $callbackUrl = app(GuestPortalLink::class)->paymentCallback($reservation);

        $paymentService = (new PaymentService)->forBranch($reservation->branch);
        $paymentData = $paymentService->initializePayment(
            $folio,
            $amount,
            $guestEmail,
            $callbackUrl
        );

        $renderer = new ImageRenderer(
            new RendererStyle(300),
            new SvgImageBackEnd
        );
        $writer = new Writer($renderer);
        $qrCode = $writer->writeString($paymentData['authorization_url']);

        return Inertia::render('guest/Payment', [
            'reservation' => [
                'confirmation_number' => $reservation->confirmation_number,
                'guest_name' => $reservation->guest_name,
            ],
            'payment' => [
                'amount' => $amount,
                'reference' => $paymentData['reference'],
                'authorization_url' => $paymentData['authorization_url'],
                'qr_code' => $qrCode,
            ],
            'folio' => [
                'balance' => $balance,
                'folio_number' => $folio->folio_number,
            ],
        ]);
    }

    public function callback(string $confirmationNumber): RedirectResponse
    {
        // Settlement is confirmed by the provider webhook, which may arrive
        // after the browser redirect. Never claim success here.
        Inertia::flash('toast', ['type' => 'info', 'message' => 'Payment received. We are confirming it with the provider; your folio updates automatically once confirmed.']);

        $reservation = Reservation::query()
            ->where('confirmation_number', $confirmationNumber)
            ->firstOrFail();

        return redirect()->to(app(GuestPortalLink::class)->folio($reservation));
    }
}
