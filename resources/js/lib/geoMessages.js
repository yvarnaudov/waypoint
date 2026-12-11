import { __ } from './i18n';

/** What to tell a runner when their location could not be had, by LocationError reason. */
export function locationProblem(reason) {
    const messages = {
        denied: __('Location is blocked for this site. Allow it in your browser settings, then scan again.'),
        timeout: __('Your phone could not find its position in time. Step into the open and scan again.'),
        unsupported: __('This phone cannot share its location, so it cannot be used in this race.'),
        unavailable: __('Your phone could not find its position. Turn on location and scan again.'),
    };

    return { title: __('We could not get your location'), message: messages[reason] ?? messages.unavailable };
}
