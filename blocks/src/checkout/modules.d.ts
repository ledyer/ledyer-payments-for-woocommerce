// WooCommerce packages are provided as globals (wc.*) at runtime and have no bundled type declarations.
declare module "@woocommerce/blocks-registry" {
    export function registerPaymentMethod( options: Record<string, unknown> ): void
}

declare module "@woocommerce/settings" {
    export function getSetting<T = unknown>( name: string, fallback?: T ): T
}

declare module "@woocommerce/block-data" {
    export const VALIDATION_STORE_KEY: string
}

declare module "@wordpress/data" {
    interface ValidationError {
        message: string
        hidden: boolean
    }

    // Only the validation store selectors and actions this integration uses.
    interface ValidationSelectors {
        getValidationError( id: string ): ValidationError | undefined
    }

    interface ValidationActions {
        setValidationErrors( errors: Record<string, ValidationError> ): void
        clearValidationError( id: string ): void
    }

    export function useSelect<T>( mapSelect: ( select: ( store: string ) => ValidationSelectors ) => T, deps?: unknown[] ): T
    export function useDispatch( store: string ): ValidationActions
}

declare module "@wordpress/html-entities" {
    export function decodeEntities( text: string ): string
}

// Re-exports React from the wp.element global. Typed with the React types it wraps.
declare module "@wordpress/element" {
    export { createElement, Fragment, useCallback, useEffect, useMemo, useRef, useState } from "react"
}
