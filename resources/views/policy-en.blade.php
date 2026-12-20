<x-guest-layout>
    <div class="pt-4 bg-gray-100">
        <div class="min-h-screen flex flex-col items-center pt-6 sm:pt-0">
            <div>
                <x-authentication-card-logo />
            </div>

            <div class="w-full sm:max-w-2xl mt-6 p-6 bg-white shadow-md overflow-hidden sm:rounded-lg prose">
                <h2>Privacy Policy</h2>
                <p>Last updated: August 22, 2026</p>
                <p class="text-sm">
                    <a href="{{ route('privacy.short') }}" class="underline">Versi Bahasa Indonesia</a>
                </p>

                <p>
                    This policy explains how EV Charge ID (&ldquo;we&rdquo;) collects, uses,
                    stores, and shares data when you use our app and website (the
                    &ldquo;Service&rdquo;). By using the Service, you agree to the practices
                    described on this page.
                </p>

                <h3>1. Information We Collect</h3>
                <ul>
                    <li>
                        <strong>Account data:</strong> your name, email address, and (optional)
                        profile photo when you sign up with email + OTP, Sign in with Apple,
                        or Google Sign-In. We do not store your third-party service
                        passwords.
                    </li>
                    <li>
                        <strong>Location data:</strong> if you allow it, we access your
                        device's location while the app is in use (when-in-use) to show
                        nearby SPKLU (public EV charging stations) on the map and calculate
                        distances. We do not keep a continuous location history on our
                        servers.
                    </li>
                    <li>
                        <strong>Usage data:</strong> the charging session records you create,
                        the vehicle and battery health (SoH) data you enter, favorites, and
                        private map pins.
                    </li>
                    <li>
                        <strong>Content you submit:</strong> reviews and photos you upload
                        for charging stations.
                    </li>
                    <li>
                        <strong>Transaction data:</strong> the status of your
                        &ldquo;Bebas Iklan&rdquo; (Ad-Free) subscription (active or not,
                        plan tier), used to show or hide ads. Payment details are processed
                        entirely by Apple and are never stored by us.
                    </li>
                    <li>
                        <strong>Technical data:</strong> standard server logs (IP address,
                        device type, time of request) for the security and reliability of
                        the Service.
                    </li>
                </ul>

                <h3>2. Ads &amp; Third-Party Data (Google AdMob)</h3>
                <p>
                    The free version of the Service shows ads through Google AdMob. To serve
                    ads, Google may collect device identifiers and ad interaction data. Ads
                    can be personalized only if:
                </p>
                <ul>
                    <li>you allow tracking through the App Tracking Transparency prompt (iOS), and/or</li>
                    <li>you give the appropriate consent on the advertising consent form (UMP) shown in the app.</li>
                </ul>
                <p>
                    If you decline, the ads you see are non-personalized. You can change this
                    choice at any time through your device's tracking settings, your Google
                    Ads settings, or by resetting your device's advertising identifier. Full
                    details on how Google uses data are available in
                    <a href="https://policies.google.com/technologies/partner-sites" target="_blank" rel="noopener">Google's Privacy Policy</a>.
                    All ads can be removed by subscribing to the &ldquo;Bebas Iklan&rdquo;
                    (Ad-Free) plan.
                </p>

                <h3>3. How We Use Data</h3>
                <ul>
                    <li>Providing core features: the SPKLU map, station details, availability, and navigation.</li>
                    <li>Storing and syncing your charging records, vehicles, and favorites across devices.</li>
                    <li>Showing community reviews and photos, and moderating content.</li>
                    <li>Managing your subscription status and &ldquo;Bebas Iklan&rdquo; (Ad-Free) entitlement.</li>
                    <li>Keeping the Service secure, preventing abuse, and improving reliability.</li>
                </ul>
                <p>We <strong>do not sell</strong> your personal data.</p>

                <h3>4. Who We Share Data With</h3>
                <ul>
                    <li><strong>Hosting providers</strong> that run the Service's servers.</li>
                    <li><strong>Google (AdMob)</strong> for advertising, as described in Section 2.</li>
                    <li><strong>Apple</strong> for payment processing and subscription validation.</li>
                    <li>
                        Government/PLN public data sources <em>receive</em> data from us as an
                        API client; we do not send your personal data to those services.
                    </li>
                </ul>
                <p>
                    We may disclose data when required by law, legal process, or an official
                    request from a competent authority.
                </p>

                <h3>5. Storage &amp; Security</h3>
                <p>
                    Account deletion currently uses a <em>soft-delete</em>: the account row
                    remains stored with a <code>deleted_at</code> marker, and access to the
                    account is revoked. Some account identity columns are changed or emptied,
                    access tokens are revoked, and the local subscription entitlement is
                    removed. This process does not physically erase all account data.
                </p>
                <p>
                    Relational data such as charging history, vehicles, battery data, and
                    other records linked to the account may be retained to preserve the
                    integrity of service records. Deleting your account also does not cancel
                    subscriptions managed through the Apple App Store or Google Play; those
                    must be cancelled separately in the relevant store. To start a request,
                    open the <a href="https://ev.sagansa.id/account-deletion">account deletion page</a>.
                </p>
                <p>
                    We apply reasonable technical and organizational measures to protect
                    data — including HTTPS transport encryption — but no system is entirely
                    risk-free.
                </p>

                <h3>6. Your Rights</h3>
                <ul>
                    <li>
                        <strong>Access &amp; correction:</strong> update your profile and
                        vehicle data directly in the app (Settings tab).
                    </li>
                    <li>
                        <strong>Account deletion:</strong> request it through the Settings tab
                        &rarr; Delete Account in the app, or via the
                        <a href="https://ev.sagansa.id/account-deletion">account deletion page</a>.
                        Accounts are soft-deleted; some relational data may be retained, as
                        described in Section 5 (Storage &amp; Security).
                    </li>
                    <li>
                        <strong>Withdrawing ad consent:</strong> through the tracking/consent
                        settings described in Section 2, or by subscribing to
                        &ldquo;Bebas Iklan&rdquo; (Ad-Free).
                    </li>
                    <li>
                        <strong>Complaints:</strong> email us at
                        <a href="mailto:admin@sagansa.id">admin@sagansa.id</a>.
                    </li>
                </ul>

                <h3>7. Children</h3>
                <p>
                    The Service is not intended for children under 13, and we do not knowingly
                    collect data from children. If you believe a child has provided data to
                    us, contact us so that the data can be deleted.
                </p>

                <h3>8. Changes to This Policy</h3>
                <p>
                    We may update this Privacy Policy from time to time. The latest version
                    is always available on this page, with the update date at the top.
                </p>

                <h3>9. Contact</h3>
                <p>
                    Questions about this policy can be emailed to
                    <a href="mailto:admin@sagansa.id">admin@sagansa.id</a>.
                </p>
            </div>
        </div>
    </div>
</x-guest-layout>
