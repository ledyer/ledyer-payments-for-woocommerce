import type { ComponentType } from "react"

/**
 * The data from CheckoutBlock::get_payment_method_data().
 */
export interface LedyerSettings {
    title: string
    description: string
    iconUrl: string
    features: string[]
    logToFile: { url: string; nonce: string }
    createOrder: { url: string }
    pending: { url: string }
    canMakePayment: { url: string; nonce: string }
    i18n: Record<
        | "companyNumber"
        | "reference1"
        | "reference1Help"
        | "reference2"
        | "reference2Help"
        | "companyNumberMissing"
        | "placeOrder"
        | "notAuthorized"
        | "genericError",
        string
    >
}

export interface LedyerAuthorizeResponse {
    state: "authorized" | "awaitingSignatory" | string
    authorizationToken?: string
}

type Unsubscribe = () => void
type Observer< T > = ( callback: ( data: T ) => unknown ) => Unsubscribe

/**
 * The subset of the props that WooCommerce passes to payment method components that this integration uses.
 */
export interface PaymentMethodProps {
    eventRegistration: {
        onPaymentSetup: Observer< void >
        onCheckoutSuccess: Observer< { processingResponse?: { paymentDetails?: Record< string, string > } } >
    }
    emitResponse: {
        responseTypes: { SUCCESS: string; ERROR: string; FAIL: string }
        noticeContexts: { PAYMENTS: string; CHECKOUT: string }
    }
    components: {
        PaymentMethodLabel: ComponentType< { text: string } >
    }
}

declare global {
    interface Window {
        ledyer?: {
            payments?: {
                api?: {
                    authorize: ( args: {
                        customer: Record< string, unknown >
                        sessionId: string
                    } ) => Promise< LedyerAuthorizeResponse >
                }
            }
        }
    }
}

/**
 * The subset of the argument that WooCommerce passes to canMakePayment() that this integration uses.
 */
export interface CanMakePaymentArgument {
    cartTotals?: { total_price?: string; currency_code?: string }
    billingAddress?: { country?: string }
}

/**
 * A Ledyer payment category, as returned by the ledyer_payments_can_make_payment endpoint.
 */
export interface PaymentCategory {
    type: string
    name: string
    description: string
    logo: string
}
