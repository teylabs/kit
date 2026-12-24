import { Form } from '@inertiajs/vue3';
import { getCurrentInstance, onBeforeUnmount } from 'vue';
import { keepFormsOnFailure, sendPageIdentity } from './formFrame';
import { keepHistoryFresh } from './freshHistory';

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
 *
 * It also installs keepHistoryFresh() (freshHistory.ts): Back and Forward onto a page from before a save read it again, so a form never refills with the values
 * the save replaced.
 *
 * And it installs keepFormsOnFailure() (formFrame.ts): a kit form's save that fails with a 500, another error page or no response keeps the form on screen with
 * its input, and says why inline with Try again, instead of Inertia's error modal or the error page.
 *
 * And sendPageIdentity() (formFrame.ts): every write sends the page's own person and workspace, so the server refuses a page drawn for someone or somewhere
 * else than the session now has (409), instead of saving it as them or into their workspace.
 */
export function applyFormDefaults(): boolean {
    keepHistoryFresh();
    keepFormsOnFailure();
    sendPageIdentity();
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
