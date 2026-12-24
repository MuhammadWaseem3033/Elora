@if (app()->environment('production'))
    <div id="cookieConsent" class="cookie-consent" hidden>

        <h3>Your privacy matters</h3>

        <p>
            We use optional analytics technologies, including Google
            Analytics and Microsoft Clarity, to understand how visitors
            explore ÉLORA and improve your browsing experience.

            Learn more in our
            <a href="{{ route('page.show', 'privacy-policy') }}" class="cookie-privacy-link">
                Privacy Policy
            </a>.
        </p>

        <div class="cookie-actions">
            <button type="button" id="acceptCookies">
                Accept Analytics
            </button>

            <button type="button" id="rejectCookies">
                Reject Analytics
            </button>
        </div>

    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {

            const banner = document.getElementById('cookieConsent');
            const settingsLink = document.getElementById('openCookieSettings');
            const acceptButton = document.getElementById('acceptCookies');
            const rejectButton = document.getElementById('rejectCookies');

            const measurementId = @json(config('services.google_analytics.measurement_id'));

            const storageKey = 'elora_cookie_consent';

            // Read saved consent safely
            function getConsent() {
                try {
                    return localStorage.getItem(storageKey);
                } catch (error) {
                    return null;
                }
            }

            // Save consent safely
            function saveConsent(value) {
                try {
                    localStorage.setItem(storageKey, value);
                    return true;
                } catch (error) {
                    return false;
                }
            }

            // Enable optional analytics
            function enableAnalytics() {

                if (measurementId) {
                    window['ga-disable-' + measurementId] = false;
                }

                if (typeof initializeAnalytics === 'function') {
                    initializeAnalytics();
                }

                if (typeof initializeClarity === 'function') {
                    initializeClarity();
                }
            }

            // Disable optional analytics
            function disableAnalytics() {

                if (measurementId) {
                    window['ga-disable-' + measurementId] = true;
                }

                if (typeof window.gtag === 'function') {
                    window.gtag('consent', 'update', {
                        analytics_storage: 'denied',
                        ad_storage: 'denied',
                        ad_user_data: 'denied',
                        ad_personalization: 'denied'
                    });
                }

                if (typeof window.clarity === 'function') {
                    window.clarity('consentv2', {
                        ad_Storage: 'denied',
                        analytics_Storage: 'denied'
                    });
                }
            }

            // Remove accessible analytics cookies
            function clearAnalyticsCookies() {

                document.cookie.split(';').forEach(function(cookie) {

                    const name = cookie.split('=')[0].trim();

                    const isGoogleCookie =
                        name === '_ga' ||
                        name.startsWith('_ga_') ||
                        name === '_gid' ||
                        name === '_gat' ||
                        name.startsWith('_gat_');

                    const isClarityCookie =
                        name === '_clck' ||
                        name === '_clsk';

                    if (isGoogleCookie || isClarityCookie) {

                        const expiry = '=; Max-Age=0; path=/';

                        document.cookie = name + expiry;

                        document.cookie = name + expiry +
                            '; domain=' + window.location.hostname;

                        document.cookie = name + expiry +
                            '; domain=.elorafashiontrends.com';
                    }
                });
            }

            // Check existing consent
            const consent = getConsent();

            if (consent === 'accepted') {

                enableAnalytics();

            } else {

                disableAnalytics();
                clearAnalyticsCookies();

                if (consent !== 'rejected') {
                    banner.hidden = false;
                }
            }

            // Open cookie settings
            if (settingsLink) {

                settingsLink.addEventListener('click', function(event) {

                    event.preventDefault();

                    banner.hidden = false;

                    acceptButton.focus();
                });
            }

            // Accept optional analytics
            acceptButton.addEventListener('click', function() {

                saveConsent('accepted');

                enableAnalytics();

                banner.hidden = true;

                if (settingsLink) {
                    settingsLink.focus();
                }
            });

            // Reject or withdraw optional analytics
            rejectButton.addEventListener('click', function() {

                const wasInitialized =
                    window.eloraAnalyticsInitialized ||
                    window.eloraClarityInitialized;

                saveConsent('rejected');

                disableAnalytics();

                clearAnalyticsCookies();

                banner.hidden = true;

                // Reload without loading optional tracking scripts
                if (wasInitialized) {

                    window.location.reload();

                } else if (settingsLink) {

                    settingsLink.focus();
                }
            });

            // Synchronize consent changes across browser tabs
            window.addEventListener('storage', function(event) {

                if (event.key === storageKey) {

                    if (event.newValue !== 'accepted') {
                        disableAnalytics();
                        clearAnalyticsCookies();
                    }

                    window.location.reload();
                }
            });

        });
    </script>
@endif
