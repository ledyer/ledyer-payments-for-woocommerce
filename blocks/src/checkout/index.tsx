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
import { getSetting } from "@woocommerce/settings"
import { VALIDATION_STORE_KEY } from "@woocommerce/block-data"
import { useDispatch, useSelect } from "@wordpress/data"
import { decodeEntities } from "@wordpress/html-entities"

import type { CanMakePaymentArgument, LedyerAuthorizeResponse, LedyerSettings, PaymentMethodProps } from "./types"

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
const post = async ( url: string, data: Record<string, string> ) => {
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
const authorizeAndCreateOrder = async ( details: Record<string, string> ): Promise<string> => {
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
        log( `Missing redirect location for order ${ orderKey }, using the fallback: ${ JSON.stringify( result ) }`, logNonce, "error" )
    }
    if ( ! location ) {
        throw new Error( i18n.genericError )
    }

    return location
}

/**
 * The canMakePayment() results, by cart total, currency and billing country. WooCommerce calls canMakePayment() on
 * every cart or address change, so Ledyer is only asked again when one of these changes.
 */
const availability = new Map<string, Promise<boolean>>()

/**
 * Whether Ledyer can be used for the cart, i.e., whether the Ledyer session has payment categories (like in the
 * classic checkout). If the check fails, Ledyer is still offered, so a network error never hides it.
 */
const canMakePayment = ( { cartTotals, billingAddress }: CanMakePaymentArgument ): Promise<boolean> => {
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

            return Boolean( response.data?.available )
        } )
        .catch( () => {
            availability.delete( key )
            return true
        } )

    availability.set( key, result )
    return result
}

const TextField = ( {
    id,
    label,
    value,
    onChange,
    help,
    error,
    required = false,
    disabled = false,
}: {
    id: string
    label: string
    value: string
    onChange: ( value: string ) => void
    help?: string
    error?: string
    required?: boolean
    disabled?: boolean
} ) => {
    const classes = [ "wc-block-components-text-input" ]
    if ( value ) {
        classes.push( "is-active" )
    }
    if ( error ) {
        classes.push( "has-error" )
    }

    return (
        <div className={ classes.join( " " ) } style={ { marginTop: "16px" } }>
            <input
                type="text"
                id={ id }
                name={ id }
                value={ value }
                required={ required }
                disabled={ disabled }
                aria-invalid={ error ? "true" : "false" }
                aria-describedby={ error ? `${ id }-error` : undefined }
                title={ help }
                onChange={ ( event ) => onChange( event.target.value ) }
            />
            <label htmlFor={ id }>{ label }</label>
            { error && (
                <div className="wc-block-components-validation-error" role="alert">
                    <p id={ `${ id }-error` }>{ error }</p>
                </div>
            ) }
        </div>
    )
}

const Fields = ( {
    values,
    setValue,
    error,
    disabled = false,
}: {
    values: Record<string, string>
    setValue?: ( field: string, value: string ) => void
    error?: string
    disabled?: boolean
} ) => {
    const onChange = ( field: string ) => ( value: string ) => setValue?.( field, value )

    return (
        <>
            { description && <p>{ description }</p> }
            <TextField
                id={ FIELD_COMPANY_NUMBER }
                label={ i18n.companyNumber }
                value={ values[ FIELD_COMPANY_NUMBER ] }
                onChange={ onChange( FIELD_COMPANY_NUMBER ) }
                error={ error }
                required
                disabled={ disabled }
            />
            <TextField
                id={ FIELD_REFERENCE_1 }
                label={ i18n.reference1 }
                help={ i18n.reference1Help }
                value={ values[ FIELD_REFERENCE_1 ] }
                onChange={ onChange( FIELD_REFERENCE_1 ) }
                disabled={ disabled }
            />
            <TextField
                id={ FIELD_REFERENCE_2 }
                label={ i18n.reference2 }
                help={ i18n.reference2Help }
                value={ values[ FIELD_REFERENCE_2 ] }
                onChange={ onChange( FIELD_REFERENCE_2 ) }
                disabled={ disabled }
            />
        </>
    )
}

const emptyValues = {
    [ FIELD_COMPANY_NUMBER ]: "",
    [ FIELD_REFERENCE_1 ]: "",
    [ FIELD_REFERENCE_2 ]: "",
}

/**
 * The payment method content. It is only rendered while Ledyer is the selected payment method, so the event handlers below only run for Ledyer orders.
 */
const Content = ( props: PaymentMethodProps ) => {
    const { eventRegistration, emitResponse } = props
    const onPaymentSetup = eventRegistration.onPaymentSetup ?? eventRegistration.onPaymentProcessing
    const { onCheckoutSuccess } = eventRegistration

    const [ values, setValues ] = useState<Record<string, string>>( emptyValues )
    const companyNumber = values[ FIELD_COMPANY_NUMBER ].trim()

    // The company number is validated through the WooCommerce validation store. While it has an error, the checkout
    // block shows it and stops the order before payment setup runs. A hidden error blocks the order but is not shown
    // until the customer tries to place the order or has edited the field.
    const { setValidationErrors, clearValidationError } = useDispatch( VALIDATION_STORE_KEY )
    const validationError = useSelect(
        ( select ) => select( VALIDATION_STORE_KEY ).getValidationError( FIELD_COMPANY_NUMBER ),
        [],
    )
    const error = validationError && ! validationError.hidden ? validationError.message : ""
    const isEditedRef = useRef( false )

    // The event handlers are registered once, so read the latest values through refs. emitResponse is a new object on
    // every render, so it must not be an effect dependency: re-subscribing on every render causes an infinite update loop.
    const valuesRef = useRef( values )
    valuesRef.current = values
    const emitResponseRef = useRef( emitResponse )
    emitResponseRef.current = emitResponse

    const setValue = ( field: string, value: string ) => {
        setValues( ( current ) => ( { ...current, [ field ]: value } ) )
        if ( FIELD_COMPANY_NUMBER === field ) {
            isEditedRef.current = true
        }
    }

    useEffect( () => {
        if ( companyNumber ) {
            clearValidationError( FIELD_COMPANY_NUMBER )
        } else {
            setValidationErrors( {
                [ FIELD_COMPANY_NUMBER ]: { message: i18n.companyNumberMissing, hidden: ! isEditedRef.current },
            } )
        }
    }, [ companyNumber, setValidationErrors, clearValidationError ] )

    // Remove the error when another payment method is selected, so it does not block that method's checkout.
    useEffect( () => () => clearValidationError( FIELD_COMPANY_NUMBER ), [ clearValidationError ] )

    useEffect( () => {
        return onPaymentSetup( () => {
            const { responseTypes } = emitResponseRef.current
            const data = Object.fromEntries(
                Object.entries( valuesRef.current ).map( ( [ key, value ] ) => [ key, value.trim() ] ),
            )

            // Fallback: the validation store normally stops the order before this runs.
            if ( ! data[ FIELD_COMPANY_NUMBER ] ) {
                return {
                    type: responseTypes.ERROR,
                    message: i18n.companyNumberMissing,
                    messageContext: emitResponseRef.current.noticeContexts.PAYMENTS,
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

    return <Fields values={ values } setValue={ setValue } error={ error } />
}

const Edit = () => <Fields values={ emptyValues } disabled />

const Label = ( props: PaymentMethodProps ) => {
    const { PaymentMethodLabel } = props.components

    return (
        <span style={ { display: "flex", alignItems: "center", justifyContent: "space-between", width: "100%" } }>
            <PaymentMethodLabel text={ title } />
            { settings.iconUrl && (
                <img src={ settings.iconUrl } alt="" style={ { maxWidth: "120px", maxHeight: "25px", marginInline: "8px" } } />
            ) }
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
