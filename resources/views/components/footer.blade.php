
<footer class="vtb-footer">

    <div class="vtb-footer-container">

        <!-- NEWSLETTER -->

        <section class="vtb-footer-newsletter">

            <div class="vtb-newsletter-content">

                <span class="vtb-footer-eyebrow">
                    The VTB Community
                </span>

                <h2>
                    Belief looks<br>
                    <em>good on you.</em>
                </h2>

                <p>
                    Be the first to discover new collections,
                    exclusive releases and stories from the
                    world of VTB.
                </p>

            </div>

            <div class="vtb-newsletter-area">

                <form id="vtb-newsletter-form"
                      class="vtb-newsletter-form">

                    <label for="vtb-newsletter-email">
                        Join our mailing list
                    </label>

                    <div class="vtb-newsletter-input">

                        <input
                            type="email"
                            id="vtb-newsletter-email"
                            name="email"
                            placeholder="Your email address"
                            autocomplete="email"
                            required
                        >

                        <button
                            type="submit"
                            aria-label="Subscribe to newsletter"
                        >

                            <svg viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="1.5">

                                <path d="M3 12h17M13 5l7 7-7 7"/>

                            </svg>

                        </button>

                    </div>

                    <p class="vtb-newsletter-note">
                        Exclusive updates. Meaningful stories.
                        No unnecessary noise.
                    </p>

                    <p id="vtb-newsletter-message"
                       class="vtb-newsletter-message"
                       role="status"
                       aria-live="polite"></p>

                </form>

            </div>

        </section>


        <!-- MAIN FOOTER -->

        <div class="vtb-footer-main">

            <!-- BRAND -->

            <div class="vtb-footer-brand">

                <a href="{{ route('home') }}"
                   class="vtb-footer-logo">

                    <img
                        src="{{ asset('images/vtb-logo.png') }}"
                        alt="VTB"
                        loading="lazy"
                    >

                </a>

                <h3>Victory Through Belief.</h3>

                <p>
                    More than clothing. A representation
                    of identity, confidence and the belief
                    that greatness begins within.
                </p>

                <span class="vtb-footer-brand-tagline">
                    Built Different.
                </span>

            </div>


            <!-- EXPLORE -->

            <div class="vtb-footer-column">

                <h4>Explore</h4>

                <a href="{{ route('home') }}">
                    Home
                </a>

                <a href="{{ route('shop.index') }}">
                    Shop all products
                </a>

                <a href="{{ route('shop.index', ['sort' => 'latest']) }}">
                    New arrivals
                </a>

                <a href="{{ route('home') }}#collections">
                    Collections
                </a>

                <a href="{{ route('home') }}#vtb-world">
                    VTB World
                </a>

                <a href="{{ route('home') }}#story">
                    Our story
                </a>

            </div>


            <!-- CUSTOMER CARE -->

            <div class="vtb-footer-column">

                <h4>Customer Care</h4>

                <span class="vtb-footer-pending">
                    Contact us
                </span>

                <span class="vtb-footer-pending">
                    Shipping & Delivery
                </span>

                <span class="vtb-footer-pending">
                    Returns & Exchanges
                </span>

                <span class="vtb-footer-pending">
                    Size guide
                </span>

                <span class="vtb-footer-pending">
                    Track your order
                </span>

                <span class="vtb-footer-pending">
                    FAQs
                </span>

            </div>


            <!-- COMMUNITY -->

            <div class="vtb-footer-column">

                <h4>Community</h4>

                <span class="vtb-footer-pending">
                    Become an influencer
                </span>

                <span class="vtb-footer-pending">
                    Influencer programme
                </span>

                <span class="vtb-footer-pending">
                    My account
                </span>

                <span class="vtb-footer-pending">
                    My wishlist
                </span>


                <!-- SOCIAL MEDIA -->

                <div class="vtb-footer-social">

                    <!-- Instagram -->

                    <span class="vtb-social-icon"
                          title="Instagram — coming soon">

                        <svg viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.5"
                             aria-hidden="true">

                            <rect x="3" y="3"
                                  width="18" height="18"
                                  rx="5"/>

                            <circle cx="12" cy="12" r="4"/>

                            <circle cx="17.5" cy="6.5" r=".8"
                                    fill="currentColor"/>

                        </svg>

                    </span>


                    <!-- TikTok -->

                    <span class="vtb-social-icon"
                          title="TikTok — coming soon">

                        <svg viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.5"
                             aria-hidden="true">

                            <path d="M14 3v12a5 5 0 1 1-5-5"/>
                            <path d="M14 3c0 4 3 6 7 6"/>

                        </svg>

                    </span>


                    <!-- X -->

                    <span class="vtb-social-icon"
                          title="X — coming soon">

                        <svg viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.5"
                             aria-hidden="true">

                            <path d="M4 4h4l12 16h-4L4 4Z"/>
                            <path d="M20 4 4 20"/>

                        </svg>

                    </span>


                    <!-- Facebook -->

                    <span class="vtb-social-icon"
                          title="Facebook — coming soon">

                        <svg viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.5"
                             aria-hidden="true">

                            <path d="M14 21v-8h3l1-4h-4V7c0-1 1-2 2-2h2V2h-3c-3 0-5 2-5 5v2H7v4h3v8"/>

                        </svg>

                    </span>

                </div>

            </div>

        </div>


        <!-- OVERSIZED BRAND STATEMENT -->

        <div class="vtb-footer-statement"
             aria-hidden="true">

            <span>VICTORY THROUGH BELIEF.</span>

        </div>


        <!-- BOTTOM FOOTER -->

        <div class="vtb-footer-bottom">

            <div class="vtb-footer-copyright">

                © {{ date('Y') }} VTB.
                All rights reserved.

            </div>

            <div class="vtb-footer-legal">

                <span class="vtb-footer-pending">
                    Privacy Policy
                </span>

                <span class="vtb-footer-pending">
                    Terms & Conditions
                </span>

            </div>

            <div class="vtb-footer-location">

                <span class="vtb-footer-location-dot"></span>

                Nigeria · {{ config('store.currency.code', 'NGN') }}

            </div>

            <button
                type="button"
                class="vtb-back-to-top"
                id="vtb-back-to-top"
            >

                Back to top

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.5">

                    <path d="M12 20V4M5 11l7-7 7 7"/>

                </svg>

            </button>

        </div>

    </div>

</footer>


<script>

    document.addEventListener('DOMContentLoaded', () => {

        const backToTop =
            document.getElementById('vtb-back-to-top');

        const newsletterForm =
            document.getElementById('vtb-newsletter-form');

        const newsletterMessage =
            document.getElementById('vtb-newsletter-message');


        // Back to top

        backToTop?.addEventListener('click', () => {

            const reducedMotion = window.matchMedia(
                '(prefers-reduced-motion: reduce)'
            ).matches;

            window.scrollTo({

                top: 0,

                behavior: reducedMotion ? 'instant' : 'smooth'

            });

        });


        // Temporary newsletter interface

        newsletterForm?.addEventListener('submit', event => {

            event.preventDefault();

            newsletterMessage.textContent =
                'Our newsletter is launching soon. Please check back later.';

            newsletterMessage.classList.add('is-visible');

        });

    });

</script>
