/**
 * Ledyer Payments for the WooCommerce Checkout block.
 *
 * Flow:
 * 1. The customer enters the company number and the optional references. They are sent with the payment data when the order is placed.
 * 2. The Store API creates the order and calls Gateway::process_payment(), which updates the Ledyer session and returns the customer data.
 * 3. On checkout success, the Ledyer SDK authorizes the payment, and the existing AJAX endpoints create the Ledyer order or mark it as pending.
 */
import { createElement, Fragment, useEffect, useRef, useState } from "@wordpress/element"
import { registerPaymentMethod } from "@woocommerce/blocks-registry"
import { TextInput, ValidatedTextInput } from "@woocommerce/blocks-components"
import { getSetting } from "@woocommerce/settings"
import { decodeEntities } from "@wordpress/html-entities"

import type {
    CanMakePaymentArgument,
    LedyerAuthorizeResponse,
    LedyerSettings,
    PaymentCategory,
    PaymentMethodProps,
} from "./types"

const settings = getSetting( "ledyer_payments_data", {} ) as LedyerSettings
const title = decodeEntities( settings.title || "Ledyer Payments" )
const description = decodeEntities( settings.description || "" )
const i18n = settings.i18n

const FIELD_COMPANY_NUMBER = "billing_company_number"
const FIELD_REFERENCE_1 = "ledyer_customer_reference_1"
const FIELD_REFERENCE_2 = "ledyer_customer_reference_2"

/**
 * Post form data to a WC AJAX endpoint and return the parsed JSON.
 */
const post = async ( url: string, data: Record< string, string > ) => {
    const response = await fetch( url, {
        method: "POST",
        credentials: "same-origin",
        body: new URLSearchParams( data ),
    } )

    return response.json()
}

/**
 * Log a message to the WooCommerce log. Errors are ignored since logging must never break the checkout.
 */
const log = ( message: string, nonce: string, level: "notice" | "error" = "notice" ) => {
    post( settings.logToFile.url, { message, level, reference: "", nonce } ).catch( () => undefined )
}

/**
 * Authorize the payment with Ledyer, then create the Ledyer order (or mark it as pending signatory).
 *
 * @returns The URL to redirect the customer to.
 * @throws Error with a customer-facing message if the payment was not authorized. Once it is authorized, nothing is
 * thrown, since a retriable error would invite the customer to pay a second time.
 */
const authorizeAndCreateOrder = async ( details: Record< string, string > ): Promise< string > => {
    const orderKey = details.ledyer_order_key
    const logNonce = details.ledyer_log_nonce || settings.logToFile.nonce

    if ( ! window.ledyer?.payments?.api ) {
        log( `Ledyer SDK not loaded for order ${ orderKey }.`, logNonce, "error" )
        throw new Error( i18n.genericError )
    }

    let authResponse: LedyerAuthorizeResponse
    try {
        authResponse = await window.ledyer.payments.api.authorize( {
            customer: JSON.parse( details.ledyer_customer || "{}" ),
            sessionId: details.ledyer_session_id,
        } )
    } catch ( error ) {
        log( `Authorization failed for order ${ orderKey }: ${ String( error ) }`, logNonce, "error" )
        throw new Error( i18n.notAuthorized )
    }

    const state = authResponse?.state
    log( `Authorization response for order ${ orderKey }: ${ state }`, logNonce )

    if ( "authorized" !== state && "awaitingSignatory" !== state ) {
        throw new Error( i18n.notAuthorized )
    }

    // The payment is authorized from here on. If the request below fails, send the customer to the thank you page
    // anyway, where maybe_confirm_order() checks the state with Ledyer and creates the Ledyer order if needed.
    let result
    try {
        result =
            "authorized" === state
                ? await post( settings.createOrder.url, {
                      state,
                      order_key: orderKey,
                      auth_token: authResponse.authorizationToken ?? "",
                      nonce: details.ledyer_create_order_nonce,
                  } )
                : await post( settings.pending.url, {
                      order_key: orderKey,
                      nonce: details.ledyer_pending_payment_nonce,
                  } )
    } catch ( error ) {
        log( `Request after authorization failed for order ${ orderKey }: ${ String( error ) }`, logNonce, "error" )
    }

    // The create order endpoint returns the order received URL even on failure, since the order is then confirmed (and retried) from the thank you page.
    const location = result?.data?.location || details.redirect
    if ( ! result?.data?.location ) {
        log(
            `Missing redirect location for order ${ orderKey }, using the fallback: ${ JSON.stringify( result ) }`,
            logNonce,
            "error",
        )
    }
    if ( ! location ) {
        throw new Error( i18n.genericError )
    }

    return location
}

/**
 * The payment categories from the last canMakePayment() check, shown like in the classic checkout. Components that
 * show them subscribe to changes, since the categories can change with the cart or the billing country.
 */
let paymentCategories: PaymentCategory[] = []
const categoryListeners = new Set< () => void >()

const setPaymentCategories = ( categories: PaymentCategory[] ) => {
    paymentCategories = categories
    categoryListeners.forEach( ( listener ) => listener() )
}

const usePaymentCategories = () => {
    const [ categories, setCategories ] = useState( paymentCategories )

    useEffect( () => {
        const listener = () => setCategories( paymentCategories )
        categoryListeners.add( listener )
        listener()
        return () => {
            categoryListeners.delete( listener )
        }
    }, [] )

    return categories
}

/**
 * The canMakePayment() results, by cart total, currency and billing country. WooCommerce calls canMakePayment() on
 * every cart or address change, so Ledyer is only asked again when one of these changes.
 */
const availability = new Map< string, Promise< boolean > >()

/**
 * Whether Ledyer can be used for the cart, i.e., whether the Ledyer session has payment categories (like in the
 * classic checkout). If the check fails, Ledyer is still offered, so a network error never hides it.
 */
const canMakePayment = ( { cartTotals, billingAddress }: CanMakePaymentArgument ): Promise< boolean > => {
    // The block editor has no cart to check.
    if ( ! settings.canMakePayment?.url ) {
        return Promise.resolve( true )
    }

    const country = billingAddress?.country ?? ""
    const key = [ cartTotals?.total_price, cartTotals?.currency_code, country ].join( "|" )
    const cached = availability.get( key )
    if ( cached ) {
        return cached
    }

    const result = post( settings.canMakePayment.url, { nonce: settings.canMakePayment.nonce } )
        .then( ( response ) => {
            if ( ! response?.success ) {
                availability.delete( key )
                return true
            }

            // The customer's address may not have been saved on the server yet. Do not cache an answer for another
            // country: WooCommerce calls canMakePayment() again once the address is saved.
            if ( response.data?.country !== country ) {
                availability.delete( key )
            }

            setPaymentCategories( Array.isArray( response.data?.categories ) ? response.data.categories : [] )
            return Boolean( response.data?.available )
        } )
        .catch( () => {
            availability.delete( key )
            return true
        } )

    availability.set( key, result )
    return result
}

const emptyValues = {
    [ FIELD_COMPANY_NUMBER ]: "",
    [ FIELD_REFERENCE_1 ]: "",
    [ FIELD_REFERENCE_2 ]: "",
}

/**
 * The field values. Kept outside the component, since it unmounts when the customer selects another payment method,
 * and the values should still be there if they switch back.
 */
let savedValues: Record< string, string > = emptyValues

/**
 * The description, or the payment categories' descriptions if there is more than one, as in the classic checkout.
 */
const Description = () => {
    const categories = usePaymentCategories()

    if ( categories.length > 1 ) {
        return (
            <ul className="ledyer-payments-block__categories">
                { categories.map( ( category ) => (
                    <li key={ category.type }>
                        <strong>{ decodeEntities( category.name ) }</strong>
                        { category.description && <> { decodeEntities( category.description ) }</> }
                    </li>
                ) ) }
            </ul>
        )
    }

    const text =
        1 === categories.length && categories[ 0 ].description
            ? decodeEntities( categories[ 0 ].description )
            : description
    return text ? <p>{ text }</p> : null
}

/**
 * The payment method content. It is only rendered while Ledyer is the selected payment method, so the event handlers below only run for Ledyer orders.
 */
const Content = ( props: PaymentMethodProps ) => {
    const { eventRegistration, emitResponse } = props
    const { onPaymentSetup, onCheckoutSuccess } = eventRegistration

    const [ values, setValues ] = useState< Record< string, string > >( savedValues )

    // The event handlers are registered once, so read the latest values through refs. emitResponse is a new object on
    // every render, so it must not be an effect dependency: re-subscribing on every render causes an infinite update loop.
    const valuesRef = useRef( values )
    valuesRef.current = values
    const emitResponseRef = useRef( emitResponse )
    emitResponseRef.current = emitResponse

    const onChange = ( field: string ) => ( value: string ) => {
        setValues( ( current ) => {
            savedValues = { ...current, [ field ]: value }
            return savedValues
        } )
    }

    useEffect( () => {
        return onPaymentSetup( () => {
            const { responseTypes, noticeContexts } = emitResponseRef.current
            const data = Object.fromEntries(
                Object.entries( valuesRef.current ).map( ( [ key, value ] ) => [ key, value.trim() ] ),
            )

            // Fallback: the required field's validation normally stops the order before this runs.
            if ( ! data[ FIELD_COMPANY_NUMBER ] ) {
                return {
                    type: responseTypes.ERROR,
                    message: i18n.companyNumberMissing,
                    messageContext: noticeContexts.PAYMENTS,
                }
            }

            return {
                type: responseTypes.SUCCESS,
                meta: { paymentMethodData: data },
            }
        } )
    }, [ onPaymentSetup ] )

    useEffect( () => {
        return onCheckoutSuccess( async ( { processingResponse } ) => {
            const { responseTypes, noticeContexts } = emitResponseRef.current
            try {
                const redirectUrl = await authorizeAndCreateOrder( processingResponse?.paymentDetails ?? {} )
                return { type: responseTypes.SUCCESS, redirectUrl }
            } catch ( e ) {
                return {
                    type: responseTypes.ERROR,
                    message: e instanceof Error && e.message ? e.message : i18n.genericError,
                    messageContext: noticeContexts.PAYMENTS,
                    retry: true,
                }
            }
        } )
    }, [ onCheckoutSuccess ] )

    // ValidatedTextInput registers the required field in the WooCommerce validation store, which stops the order and
    // shows the error while it is empty, and removes the error when it unmounts (e.g., another payment method is selected).
    return (
        <div className="ledyer-payments-block">
            <Description />
            <ValidatedTextInput
                id={ FIELD_COMPANY_NUMBER }
                label={ i18n.companyNumber }
                value={ values[ FIELD_COMPANY_NUMBER ] }
                onChange={ onChange( FIELD_COMPANY_NUMBER ) }
                errorMessage={ i18n.companyNumberMissing }
                required
            />
            <TextInput
                id={ FIELD_REFERENCE_1 }
                label={ i18n.reference1 }
                help={ i18n.reference1Help }
                value={ values[ FIELD_REFERENCE_1 ] }
                onChange={ onChange( FIELD_REFERENCE_1 ) }
            />
            <TextInput
                id={ FIELD_REFERENCE_2 }
                label={ i18n.reference2 }
                help={ i18n.reference2Help }
                value={ values[ FIELD_REFERENCE_2 ] }
                onChange={ onChange( FIELD_REFERENCE_2 ) }
            />
        </div>
    )
}

/**
 * The preview in the block editor. It has no cart, so it shows the settings description and disabled fields.
 */
const Edit = () => (
    <div className="ledyer-payments-block">
        { description && <p>{ description }</p> }
        <TextInput
            id={ FIELD_COMPANY_NUMBER }
            label={ i18n.companyNumber }
            value=""
            onChange={ () => undefined }
            disabled
        />
        <TextInput
            id={ FIELD_REFERENCE_1 }
            label={ i18n.reference1 }
            help={ i18n.reference1Help }
            value=""
            onChange={ () => undefined }
            disabled
        />
        <TextInput
            id={ FIELD_REFERENCE_2 }
            label={ i18n.reference2 }
            help={ i18n.reference2Help }
            value=""
            onChange={ () => undefined }
            disabled
        />
    </div>
)

/**
 * The label. With a single payment category, its name and logo are used, as in the classic checkout.
 */
const Label = ( props: PaymentMethodProps ) => {
    const { PaymentMethodLabel } = props.components
    const categories = usePaymentCategories()
    const category = 1 === categories.length ? categories[ 0 ] : null

    const text = category?.name ? decodeEntities( category.name ) : title
    const icon = category?.logo || settings.iconUrl

    return (
        <span className="ledyer-payments-block__label">
            <PaymentMethodLabel text={ text } />
            { icon && <img className="ledyer-payments-block__icon" src={ icon } alt="" /> }
        </span>
    )
}

registerPaymentMethod( {
    name: "ledyer_payments",
    label: <Label { ...( {} as PaymentMethodProps ) } />,
    content: <Content { ...( {} as PaymentMethodProps ) } />,
    edit: <Edit />,
    canMakePayment,
    ariaLabel: title,
    placeOrderButtonLabel: i18n.placeOrder,
    supports: {
        features: settings.features ?? [ "products" ],
    },
} )
