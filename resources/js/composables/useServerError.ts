/**
 * Laravel validation and abort messages are safe in development, where they
 * explain what actually failed. In production the fallback is the only thing
 * the user sees: server text can leak internals and is not written for them.
 */
export function useServerError() {
    const showDetails = import.meta.env.DEV;

    return (errors: Record<string, unknown> | undefined, fallback: string): string => {
        if (!showDetails) {
            return fallback;
        }

        const first = Object.values(errors ?? {}).find(
            (value): value is string => typeof value === 'string' && value !== '',
        );

        return first ?? fallback;
    };
}
