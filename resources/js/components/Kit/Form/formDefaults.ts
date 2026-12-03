import { Form } from '@inertiajs/vue3';
import { getCurrentInstance, onBeforeUnmount } from 'vue';

type FormComponent = {
    props?: Record<string, { default?: unknown }>;
    setup?: (props: unknown, context: unknown) => unknown;
};

let guarded = false;

/**
 * Makes `setDefaultsOnSuccess` true by default on every Inertia `<Form>`: after a successful submit the submitted values become the
 * defaults, so a saved form is no longer dirty and the leave-page prompt stops (useForm already behaves this way). Call it once in the
 * app's entry, before mounting. A form can still opt out with `:set-defaults-on-success="false"`. Returns whether the default was set
 * (false when this Inertia version has no such prop).
 *
 * A submit whose response is another page unmounts the form before Inertia's onSuccess runs, and Inertia (3.x, up to 3.11 at least) then
 * reads the unmounted form: `new FormData(null)` throws an unhandled rejection. So a `<Form>` turns its own setDefaultsOnSuccess off as it
 * unmounts: there is nothing left to take defaults from.
 */
export function applyFormDefaults(): boolean {
    const form = Form as unknown as FormComponent;

    if (!form.props?.setDefaultsOnSuccess) {
        return false;
    }

    form.props.setDefaultsOnSuccess.default = true;

    if (!guarded && typeof form.setup === 'function') {
        const setup = form.setup;

        // Two parameters, as the original's: Vue passes setup its context only when setup declares one.
        form.setup = function (
            this: unknown,
            props: unknown,
            context: unknown,
        ) {
            const instance = getCurrentInstance();

            onBeforeUnmount(() => {
                if (instance) {
                    (
                        instance.props as Record<string, unknown>
                    ).setDefaultsOnSuccess = false;
                }
            });

            return setup.call(this, props, context);
        };
        guarded = true;
    }

    return true;
}
