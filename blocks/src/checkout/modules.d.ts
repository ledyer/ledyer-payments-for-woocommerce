// WooCommerce packages are provided as globals (wc.*) at runtime and have no bundled type declarations.
declare module "@woocommerce/blocks-registry" {
    export function registerPaymentMethod( options: Record< string, unknown > ): void
}

declare module "@woocommerce/settings" {
    export function getSetting< T = unknown >( name: string, fallback?: T ): T
}

declare module "@woocommerce/blocks-components" {
    import type { ComponentType } from "react"

    interface TextInputProps {
        id: string
        label: string
        value: string
        onChange: ( value: string ) => void
        help?: string
        required?: boolean
        disabled?: boolean
    }

    export const TextInput: ComponentType< TextInputProps >
    export const ValidatedTextInput: ComponentType< TextInputProps & { errorMessage?: string } >
}

declare module "@wordpress/html-entities" {
    export function decodeEntities( text: string ): string
}

// Re-exports React from the wp.element global. Typed with the React types it wraps.
declare module "@wordpress/element" {
    export { createElement, Fragment, useCallback, useEffect, useMemo, useRef, useState } from "react"
}
