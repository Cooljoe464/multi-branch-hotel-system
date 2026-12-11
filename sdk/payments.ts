/**
 * HospitalityOS Platform Payment & Booking SDK for tenant mobile/web apps.
 * Tenants store gateway keys in platform settings; apps integrate only with
 * this SDK and never embed Stripe, PayPal, Paystack, or Flutterwave SDKs.
 */

export interface PaymentSdkConfig {
    baseUrl: string;
    secretApiKey: string;
}

export interface CreatePaymentIntentInput {
    holdId: number;
    guestName: string;
    guestEmail: string;
    guestPhone?: string;
    adults: number;
    children?: number;
    idempotencyKey: string;
}

export interface PaymentIntentData {
    id: number;
    status: 'initializing' | 'pending' | 'paid' | 'failed' | 'expired';
    checkout_url: string | null;
    hosted_checkout_url?: string;
    amount_minor: number;
    currency_code: string;
    expires_at: string;
    booking_access_token?: string;
    reservation_id?: number | null;
    confirmation_number?: string | null;
}

export class HospitalityPaymentSdk {
    private readonly baseUrl: string;

    private readonly secretApiKey: string;

    constructor(config: PaymentSdkConfig) {
        this.baseUrl = config.baseUrl.replace(/\/+$/, '');
        this.secretApiKey = config.secretApiKey;
    }

    async createPaymentIntent(
        input: CreatePaymentIntentInput,
    ): Promise<PaymentIntentData> {
        const response = await fetch(
            `${this.baseUrl}/public/v1/payments/intents`,
            {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-API-Key': this.secretApiKey,
                    'Idempotency-Key': input.idempotencyKey,
                },
                body: JSON.stringify({
                    hold_id: input.holdId,
                    guest_name: input.guestName,
                    guest_email: input.guestEmail,
                    guest_phone: input.guestPhone ?? null,
                    adults: input.adults,
                    children: input.children ?? 0,
                }),
            },
        );

        if (!response.ok) {
            throw new Error(
                `Failed to create payment intent (${response.status})`,
            );
        }

        const payload = (await response.json()) as { data: PaymentIntentData };

        return payload.data;
    }

    async getPaymentIntentStatus(intentId: number): Promise<PaymentIntentData> {
        const response = await fetch(
            `${this.baseUrl}/public/v1/payments/intents/${intentId}`,
            {
                method: 'GET',
                headers: {
                    Accept: 'application/json',
                    'X-API-Key': this.secretApiKey,
                },
            },
        );

        if (!response.ok) {
            throw new Error(
                `Failed to fetch payment intent status (${response.status})`,
            );
        }

        const payload = (await response.json()) as { data: PaymentIntentData };

        return payload.data;
    }

    async waitForPayment(
        intentId: number,
        options: { intervalMs?: number; timeoutMs?: number } = {},
    ): Promise<PaymentIntentData> {
        const intervalMs = options.intervalMs ?? 2000;
        const timeoutMs = options.timeoutMs ?? 120000;
        const startedAt = Date.now();

        while (Date.now() - startedAt < timeoutMs) {
            const intent = await this.getPaymentIntentStatus(intentId);

            if (
                intent.status === 'paid' ||
                intent.status === 'failed' ||
                intent.status === 'expired'
            ) {
                return intent;
            }

            await new Promise((resolve) => setTimeout(resolve, intervalMs));
        }

        throw new Error(`Timed out waiting for payment intent ${intentId}`);
    }
}
