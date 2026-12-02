
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>VTB — Victory Through Belief</title>

    <meta name="description"
          content="VTB — Victory Through Belief. Built Different. Discover modern fashion and an immersive shopping experience.">

    <link rel="icon"
          type="image/png"
          href="{{ asset('images/vtb-logo.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            --vtb-black: #101010;
            --vtb-ivory: #f6f5f2;
            --vtb-silver: #a5a5a5;
            --vtb-border: #deddd9;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            background: var(--vtb-ivory);
            color: var(--vtb-black);
            font-family: 'DM Sans', sans-serif;
        }

        .vtb-serif {
            font-family: 'Bodoni Moda', Georgia, serif;
        }

        .vtb-reveal {
            opacity: 0;
            transform: translateY(35px);
            transition: opacity .8s ease, transform .8s ease;
        }

        .vtb-reveal.is-visible {
            opacity: 1;
            transform: translateY(0);
        }

        .vtb-image-zoom {
            transition: transform 1s cubic-bezier(.2,.7,.2,1);
        }

        .group:hover .vtb-image-zoom {
            transform: scale(1.055);
        }

        .vtb-outline-text {
            color: transparent;
            -webkit-text-stroke: 1px rgba(255,255,255,.35);
        }

        @media (prefers-reduced-motion: reduce) {

            html {
                scroll-behavior: auto;
            }

            .vtb-reveal {
                opacity: 1;
                transform: none;
                transition: none;
            }

            .vtb-image-zoom {
                transition: none;
            }
        }

        /* ==========================================
   VTB HOMEPAGE TYPOGRAPHY REFINEMENT
========================================== */

.vtb-home {
    font-family: 'DM Sans', sans-serif;
    -webkit-font-smoothing: antialiased;
}

/* Premium editorial headings */

.vtb-home main h1,
.vtb-home main h2,
.vtb-home main h3 {
    max-width: 100%;
}

.vtb-home .vtb-serif {
    font-family: 'Bodoni Moda', Georgia, serif;
    font-weight: 400;
    letter-spacing: -0.025em;
    line-height: 1.12;
    overflow-wrap: break-word;
}

/* Hero typography */

.vtb-home #home h1 {
    font-size: clamp(3rem, 6.5vw, 6.5rem);
    line-height: 1.08;
    letter-spacing: -0.035em;
    margin-bottom: 12px;
}

.vtb-home #home p {
    font-size: 15px;
    line-height: 1.9;
    max-width: 440px;
}

/* Collection heading */

.vtb-home #collections h2 {
    font-size: clamp(2.8rem, 5.5vw, 5rem);
    line-height: 1.12;
    letter-spacing: -0.025em;
}

/* Editorial card headings */

.vtb-home #collections h3 {
    font-size: clamp(1.8rem, 3vw, 3.2rem);
    line-height: 1.15;
    letter-spacing: -0.02em;
}

/* Featured products */

.vtb-home #featured h2 {
    font-size: clamp(2.8rem, 5.5vw, 5rem);
    line-height: 1.12;
}

.vtb-home #featured h3 {
    font-family: 'DM Sans', sans-serif;
    font-size: 14px;
    font-weight: 600;
    line-height: 1.6;
    letter-spacing: 0.04em;
}

/* VTB World */

.vtb-home #vtb-world h2 {
    font-size: clamp(3rem, 7vw, 7rem);
    line-height: 1.12;
    letter-spacing: -0.035em;
}

/* Brand story */

.vtb-home #story h2 {
    font-size: clamp(2.8rem, 4.8vw, 5.2rem);
    line-height: 1.15;
    letter-spacing: -0.025em;
}

/* Final campaign */

.vtb-home main > section:last-child h2 {
    font-size: clamp(3rem, 7vw, 7rem);
    line-height: 1.1;
    letter-spacing: -0.035em;
}

/* Paragraph readability */

.vtb-home #collections p,
.vtb-home #story p,
.vtb-home #vtb-world p {
    line-height: 1.9;
}

/* Footer typography */

.vtb-home footer h2 {
    font-size: clamp(2rem, 3.5vw, 3.5rem);
    line-height: 1.2;
    letter-spacing: -0.02em;
}

.vtb-home footer p {
    line-height: 1.8;
}

/* Prevent grid and flex content overflow */

.vtb-home main .grid > *,
.vtb-home main .flex > * {
    min-width: 0;
}

/* ==========================================
   TABLET RESPONSIVENESS
========================================== */

@media (min-width: 768px) and (max-width: 1023px) {

    .vtb-home #collections,
    .vtb-home #featured,
    .vtb-home #story {
        padding-left: 40px;
        padding-right: 40px;
    }

    .vtb-home #home h1 {
        font-size: clamp(3.5rem, 8vw, 5.5rem);
    }

}

/* ==========================================
   MOBILE RESPONSIVENESS
========================================== */

@media (max-width: 767px) {

    .vtb-home #home {
        min-height: 680px;
    }

    .vtb-home #home h1 {
        font-size: clamp(2.7rem, 10.5vw, 4.5rem);
        line-height: 1.12;
        letter-spacing: -0.025em;
    }

    .vtb-home #home p {
        font-size: 14px;
        line-height: 1.85;
    }

    .vtb-home #collections,
    .vtb-home #featured,
    .vtb-home #story {
        padding-left: 24px;
        padding-right: 24px;
        padding-top: 80px;
        padding-bottom: 80px;
    }

    .vtb-home #collections h2,
    .vtb-home #featured h2,
    .vtb-home #story h2 {
        font-size: clamp(2.4rem, 9vw, 3.8rem);
        line-height: 1.15;
        letter-spacing: -0.025em;
    }

    .vtb-home #vtb-world h2 {
        font-size: clamp(2.8rem, 10vw, 4.5rem);
        line-height: 1.15;
    }

    .vtb-home main > section:last-child h2 {
        font-size: clamp(3rem, 11vw, 5rem);
        line-height: 1.12;
    }

    .vtb-home #collections h3 {
        font-size: 28px;
        line-height: 1.2;
    }

    .vtb-home #featured h3 {
        font-size: 13px;
        line-height: 1.6;
    }

    .vtb-home footer h2 {
        font-size: 32px;
        line-height: 1.2;
    }

}

/* Small mobile devices */

@media (max-width: 374px) {

    .vtb-home #home h1 {
        font-size: 2.5rem;
    }

    .vtb-home #collections,
    .vtb-home #featured,
    .vtb-home #story {
        padding-left: 18px;
        padding-right: 18px;
    }

    .vtb-home #vtb-world h2 {
        font-size: 2.5rem;
    }

}
    </style>

</head>

<body class="vtb-home overflow-x-clip antialiased">

    <!-- ====================================== -->
    <!-- GLOBAL NAVIGATION -->
    <!-- ====================================== -->

    <x-navbar />

    <main>

        <!-- ====================================== -->
        <!-- 01. CINEMATIC HERO -->
        <!-- ====================================== -->

        <section
            id="home"
            class="relative isolate flex min-h-[720px] items-center overflow-hidden bg-[#191919] text-white md:min-h-[850px]"
        >

            <div class="absolute inset-0 -z-10">

                <img
                    src="{{ asset('images/vtb-hero.png') }}"
                    alt="Models wearing the VTB signature pink T-shirt"
                    class="h-full w-full object-cover object-[60%_center] lg:object-center"
                    fetchpriority="high"
                    decoding="async"
                >

                <div class="absolute inset-0 bg-gradient-to-r from-black/85 via-black/45 to-transparent"></div>

                <div class="absolute inset-0 bg-gradient-to-t from-black/40 via-transparent to-transparent"></div>

            </div>

            <div class="relative mx-auto w-full max-w-[1600px] px-6 py-32 sm:px-10 lg:px-16">

                <div class="max-w-[620px]">

                    <div class="mb-7 flex items-center gap-4">

                        <span class="h-px w-10 bg-white/80"></span>

                        <span class="text-[10px] font-medium uppercase tracking-[0.35em] text-white/80">
                            VTB / Built Different
                        </span>

                    </div>

                    <h1 class="vtb-serif text-[clamp(3.5rem,7vw,7rem)] font-normal uppercase leading-[.98] tracking-[-.055em]">

                        Victory<br>
                        Through<br>
                        Belief.

                    </h1>

                    <p class="mt-8 max-w-sm text-sm leading-7 text-white/80 md:text-base">

                        More than what you wear. A statement of who you are.

                    </p>

                    <div class="mt-10 flex flex-wrap gap-4">

                        <a
                            href="#collections"
                            class="inline-flex min-h-12 items-center justify-center gap-5 bg-white px-7 text-[11px] font-bold uppercase tracking-[.13em] text-black transition hover:bg-[#dedede]"
                        >

                            Explore Collection

                            <span>↗</span>

                        </a>

                        <a
                            href="#vtb-world"
                            class="inline-flex min-h-12 items-center justify-center gap-5 border border-white/60 px-7 text-[11px] font-bold uppercase tracking-[.13em] text-white transition hover:bg-white hover:text-black"
                        >

                            Enter VTB World

                            <span>↗</span>

                        </a>

                    </div>

                </div>

            </div>

            <div class="absolute bottom-7 left-6 right-6 flex items-center justify-between border-t border-white/25 pt-4 text-[9px] uppercase tracking-[.22em] text-white/70 sm:left-10 sm:right-10 lg:left-16 lg:right-16">

                <span>Victory Through Belief</span>

                <span class="hidden sm:inline">
                    Discover the VTB Experience
                </span>

                <span>01 / 05</span>

            </div>

        </section>


        <!-- ====================================== -->
        <!-- BRAND STATEMENT -->
        <!-- ====================================== -->

        <section class="overflow-hidden border-b border-black/10 bg-[#eceae6] py-7">

            <div class="mx-auto flex max-w-[1600px] flex-wrap items-center justify-center gap-x-10 gap-y-3 px-6 text-center text-[10px] font-semibold uppercase tracking-[.28em] text-black/65 md:justify-between">

                <span>Victory Through Belief</span>

                <span class="text-black/25">✦</span>

                <span>Built Different</span>

                <span class="text-black/25">✦</span>

                <span>Wear Your Belief</span>

            </div>

        </section>


        <!-- ====================================== -->
        <!-- 02. COLLECTION INTRO -->
        <!-- ====================================== -->

        <section
            id="collections"
            class="scroll-mt-32 bg-[#f6f5f2] px-6 pb-24 pt-24 sm:px-10 lg:px-16 lg:pb-32 lg:pt-32"
        >

            <div class="mx-auto max-w-[1500px]">

                <div class="vtb-reveal mb-14 flex flex-col justify-between gap-8 md:flex-row md:items-end">

                    <div>

                        <p class="mb-5 text-[10px] font-bold uppercase tracking-[.35em] text-black/50">

                            01 / The Collection

                        </p>

                        <h2 class="vtb-serif max-w-2xl text-5xl uppercase leading-[1.05] tracking-[-.05em] md:text-7xl">

                            Everyday.<br>

                            <span class="italic">
                                Elevated.
                            </span>

                        </h2>

                    </div>

                    <p class="max-w-sm text-sm leading-8 text-black/60">

                        Essential silhouettes. Distinctive details.
                        Pieces designed to express confidence without
                        saying too much.

                    </p>

                </div>


                <!-- COLLECTION EDITORIAL GRID -->

                <div class="grid gap-5 lg:grid-cols-12">

                    <!-- LARGE CAMPAIGN CARD -->

                    <a
                        href="#featured"
                        class="group relative block min-h-[520px] overflow-hidden bg-[#d5d2ce] lg:col-span-7 lg:min-h-[720px]"
                    >

                        <img
                            src="{{ asset('images/vtb-collection.jpg') }}"
                            alt="VTB signature collection editorial campaign"
                            class="vtb-image-zoom absolute inset-0 h-full w-full object-cover object-center"
                            loading="lazy"
                            decoding="async"
                        >

                        <div class="absolute inset-0 bg-gradient-to-t from-black/75 via-transparent to-transparent"></div>

                        <div class="absolute bottom-0 left-0 right-0 flex items-end justify-between gap-4 p-8 text-white md:p-10">

                            <div>

                                <p class="mb-3 text-[10px] uppercase tracking-[.3em] text-white/75">

                                    VTB Essentials

                                </p>

                                <h3 class="vtb-serif text-4xl uppercase md:text-5xl">

                                    The Signature

                                </h3>

                            </div>

                            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full border border-white/60 text-xl transition group-hover:bg-white group-hover:text-black">

                                ↗

                            </span>

                        </div>

                    </a>


                    <!-- PRODUCT EDITORIAL CARD -->

                    <a
                        href="#featured"
                        class="group relative block min-h-[520px] overflow-hidden bg-[#e9e6e1] lg:col-span-5 lg:min-h-[720px]"
                    >

                        <img
                            src="{{ asset('images/vtb-pink-front.jpg') }}"
                            alt="VTB signature pink T-shirt front view"
                            class="vtb-image-zoom absolute inset-0 h-full w-full object-contain p-10 md:p-14"
                            loading="lazy"
                            decoding="async"
                        >

                        <div class="absolute bottom-0 left-0 right-0 flex items-end justify-between gap-4 bg-gradient-to-t from-[#e9e6e1] via-[#e9e6e1]/90 to-transparent p-8 md:p-10">

                            <div>

                                <p class="mb-3 text-[10px] uppercase tracking-[.3em] text-black/50">

                                    Featured Piece

                                </p>

                                <h3 class="vtb-serif text-4xl uppercase md:text-5xl">

                                    Signature Tee

                                </h3>

                            </div>

                            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full border border-black/40 text-xl transition group-hover:bg-black group-hover:text-white">

                                ↗

                            </span>

                        </div>

                    </a>

                </div>

            </div>

        </section>


        <!-- ====================================== -->
        <!-- 03. FEATURED PRODUCTS -->
        <!-- ====================================== -->

        <section
            id="featured"
            class="scroll-mt-32 border-t border-black/10 bg-white px-6 py-24 sm:px-10 lg:px-16 lg:py-32"
        >

            <div class="mx-auto max-w-[1500px]">

                <div class="vtb-reveal mb-14 flex flex-col justify-between gap-6 md:flex-row md:items-end">

                    <div>

                        <p class="mb-5 text-[10px] font-bold uppercase tracking-[.35em] text-black/50">

                            02 / Featured Pieces

                        </p>

                        <h2 class="vtb-serif text-5xl uppercase tracking-[-.05em] md:text-7xl">

                            The Essentials.

                        </h2>

                    </div>

                    <span class="text-[11px] font-semibold uppercase tracking-[.2em] text-black/50">

                        VTB Signature Collection

                    </span>

                </div>


                <div class="grid gap-6 md:grid-cols-2 lg:grid-cols-3">

                    <!-- PRODUCT FRONT -->

                    <article class="group">

                        <div class="relative flex aspect-[4/5] items-center justify-center overflow-hidden bg-[#f1efeb]">

                            <span class="absolute left-5 top-5 z-10 bg-white px-3 py-2 text-[9px] font-bold uppercase tracking-[.2em]">

                                Signature

                            </span>

                            <img
                                src="{{ asset('images/vtb-pink-front.jpg') }}"
                                alt="VTB pink signature T-shirt"
                                class="vtb-image-zoom h-full w-full object-contain p-8"
                                loading="lazy"
                                decoding="async"
                            >

                        </div>

                        <div class="mt-5 flex items-start justify-between gap-4">

                            <div>

                                <h3 class="text-sm font-bold uppercase tracking-[.08em]">

                                    VTB Signature Tee

                                </h3>

                                <p class="mt-2 text-xs text-black/50">

                                    Pink / Front

                                </p>

                            </div>

                            <span class="text-xs text-black/50">

                                Price TBC

                            </span>

                        </div>

                    </article>


                    <!-- PRODUCT BACK -->

                    <article class="group">

                        <div class="relative flex aspect-[4/5] items-center justify-center overflow-hidden bg-[#f1efeb]">

                            <span class="absolute left-5 top-5 z-10 bg-white px-3 py-2 text-[9px] font-bold uppercase tracking-[.2em]">

                                Detail

                            </span>

                            <img
                                src="{{ asset('images/vtb-pink-back.jpg') }}"
                                alt="Back of the VTB signature T-shirt"
                                class="vtb-image-zoom h-full w-full object-contain p-8"
                                loading="lazy"
                                decoding="async"
                            >

                        </div>

                        <div class="mt-5 flex items-start justify-between gap-4">

                            <div>

                                <h3 class="text-sm font-bold uppercase tracking-[.08em]">

                                    Signature Tee — Back

                                </h3>

                                <p class="mt-2 text-xs text-black/50">

                                    Victory Through Belief Print

                                </p>

                            </div>

                            <span class="text-xs text-black/50">

                                Pink

                            </span>

                        </div>

                    </article>


                    <!-- CAMPAIGN PRODUCT -->

                    <article class="group md:col-span-2 lg:col-span-1">

                        <div class="relative aspect-[4/5] overflow-hidden bg-[#dedbd7]">

                            <span class="absolute left-5 top-5 z-10 bg-white px-3 py-2 text-[9px] font-bold uppercase tracking-[.2em]">

                                Campaign

                            </span>

                            <img
                                src="{{ asset('images/vtb-look.jpg') }}"
                                alt="Model wearing VTB signature clothing"
                                class="vtb-image-zoom h-full w-full object-cover object-center"
                                loading="lazy"
                                decoding="async"
                            >

                        </div>

                        <div class="mt-5 flex items-start justify-between gap-4">

                            <div>

                                <h3 class="text-sm font-bold uppercase tracking-[.08em]">

                                    The VTB Look

                                </h3>

                                <p class="mt-2 text-xs text-black/50">

                                    Signature Collection

                                </p>

                            </div>

                            <span class="text-xs text-black/50">

                                Explore

                            </span>

                        </div>

                    </article>

                </div>


                <!-- SHOP BUTTON -->

                <div class="mt-14 flex justify-center">

                    <a
                        href="{{ route('shop.index') }}"
                        class="group inline-flex min-h-[54px] items-center justify-center gap-12 border border-black bg-black px-9 text-[11px] font-semibold uppercase tracking-[.18em] text-white transition hover:bg-transparent hover:text-black"
                    >

                        Shop the Collection

                        <span class="text-lg transition-transform group-hover:-translate-y-1 group-hover:translate-x-1">

                            ↗

                        </span>

                    </a>

                </div>

                <p class="mt-6 text-center text-xs leading-6 text-black/45">

                    Additional colours, sizes and prices will be added once confirmed by VTB.

                </p>

            </div>

        </section>


        <!-- ====================================== -->
        <!-- 04. VTB WORLD -->
        <!-- INTERACTIVE THREE.JS SHOWROOM -->
        <!-- ====================================== -->

        <section
            id="vtb-world"
            class="scroll-mt-32 overflow-hidden bg-[#101010] text-white"
        >

            <div class="mx-auto max-w-[1600px] px-6 pb-14 pt-24 sm:px-10 lg:px-16 lg:pt-32">

                <div class="vtb-reveal flex flex-col justify-between gap-10 lg:flex-row lg:items-end">

                    <div>

                        <p class="mb-6 text-[10px] font-semibold uppercase tracking-[.35em] text-white/50">

                            03 / Beyond Shopping

                        </p>

                        <h2 class="vtb-serif text-[clamp(4rem,9vw,9rem)] uppercase leading-[.95] tracking-[-.06em]">

                            Enter<br>

                            <span class="vtb-outline-text italic">

                                VTB World.

                            </span>

                        </h2>

                    </div>

                    <div class="max-w-sm pb-2">

                        <p class="text-sm leading-8 text-white/60">

                            A new way to experience the brand.
                            Step inside an immersive digital boutique
                            and explore the VTB collection in three dimensions.

                        </p>

                        <a
                            href="#vtb-showroom"
                            class="mt-8 inline-flex items-center gap-5 border-b border-white/70 pb-3 text-[11px] font-bold uppercase tracking-[.2em] transition hover:text-white/60"
                        >

                            Explore the Showroom

                            <span>↗</span>

                        </a>

                    </div>

                </div>

            </div>


            <!-- THREE.JS CONTAINER -->
            <!-- KEEP THESE IDS FOR STORE.JS -->

            <div
                id="vtb-showroom"
                class="relative h-[540px] scroll-mt-32 overflow-hidden bg-[#242424] md:h-[720px]"
            >

                <div
                    id="vtb-hero-scene"
                    class="absolute inset-0 h-full w-full"
                ></div>


                <!-- SHOWROOM LABEL -->

                <div class="pointer-events-none absolute left-5 top-5 z-10 border border-white/20 bg-black/45 px-4 py-3 text-[9px] uppercase tracking-[.25em] text-white/75 backdrop-blur-md md:left-10 md:top-10">

                    VTB / Virtual Boutique

                </div>


                <!-- MOVEMENT INSTRUCTIONS -->

                <div class="pointer-events-none absolute bottom-5 left-5 right-5 z-10 flex flex-wrap items-center justify-between gap-3 border-t border-white/25 pt-4 text-[9px] uppercase tracking-[.18em] text-white/75 md:bottom-10 md:left-10 md:right-10">

                    <span>

                        Desktop: WASD / Arrow Keys · Click Floor to Walk

                    </span>

                    <span class="hidden sm:inline">

                        Mobile: Touch Controls

                    </span>

                </div>

            </div>


            <div class="border-t border-white/10 px-6 py-7 text-center text-[10px] uppercase tracking-[.25em] text-white/45">

                Experience the collection beyond the ordinary

            </div>

        </section>


        <!-- ====================================== -->
        <!-- 05. BRAND STORY -->
        <!-- ====================================== -->

        <section
            id="story"
            class="scroll-mt-32 bg-[#eae8e3] px-6 py-24 sm:px-10 lg:px-16 lg:py-32"
        >

            <div class="mx-auto grid max-w-[1500px] items-center gap-12 lg:grid-cols-12 lg:gap-20">

                <!-- STORY IMAGE -->

                <div class="vtb-reveal lg:col-span-6">

                    <div class="group relative aspect-[4/5] overflow-hidden bg-[#d5d2ce]">

                        <img
                            src="{{ asset('images/vtb-story.jpg') }}"
                            alt="VTB fashion editorial representing confidence and individuality"
                            class="vtb-image-zoom h-full w-full object-cover object-center"
                            loading="lazy"
                            decoding="async"
                        >

                        <div class="absolute inset-0 bg-gradient-to-t from-black/50 via-transparent to-transparent"></div>

                        <span class="absolute bottom-7 left-7 text-[10px] font-semibold uppercase tracking-[.3em] text-white">

                            Victory Through Belief / 2026

                        </span>

                    </div>

                </div>


                <!-- STORY CONTENT -->

                <div class="vtb-reveal lg:col-span-6">

                    <p class="mb-7 text-[10px] font-bold uppercase tracking-[.35em] text-black/50">

                        04 / The Philosophy

                    </p>

                    <h2 class="vtb-serif text-[clamp(3.2rem,5vw,6rem)] uppercase leading-[1.02] tracking-[-.06em]">

                        Belief Is<br>

                        <span class="italic">

                            The Beginning.

                        </span>

                    </h2>

                    <div class="mt-12 h-px w-16 bg-black"></div>

                    <p class="mt-9 text-lg leading-9 text-black/75">

                        Victory Through Belief is more than a name.
                        It's a mindset.

                    </p>

                    <p class="mt-6 max-w-lg text-sm leading-8 text-black/55">

                        Built around confidence, individuality and the
                        courage to stand apart. Every piece carries a
                        simple message: believe in what makes you different.

                    </p>

                    <p class="mt-10 text-[11px] font-bold uppercase tracking-[.25em]">

                        Built Different.

                    </p>

                </div>

            </div>

        </section>


        <!-- ====================================== -->
        <!-- 06. FINAL CAMPAIGN -->
        <!-- ====================================== -->

        <section class="relative isolate flex min-h-[550px] items-center overflow-hidden bg-[#171717] text-white lg:min-h-[680px]">

            <div class="absolute inset-0 -z-10">

                <img
                    src="{{ asset('images/vtb-campaign.jpg') }}"
                    alt="VTB Built Different fashion campaign"
                    class="h-full w-full object-cover object-center"
                    loading="lazy"
                    decoding="async"
                >

                <div class="absolute inset-0 bg-black/65"></div>

            </div>


            <div class="mx-auto w-full max-w-[1500px] px-6 py-24 text-center sm:px-10">

                <p class="mb-8 text-[10px] uppercase tracking-[.4em] text-white/70">

                    Victory Through Belief

                </p>

                <h2 class="vtb-serif text-[clamp(4rem,9vw,9rem)] uppercase leading-none tracking-[-.06em]">

                    Built<br>
                    Different.

                </h2>

                <a
                    href="#collections"
                    class="mt-10 inline-flex min-h-12 items-center justify-center gap-5 bg-white px-8 text-[11px] font-bold uppercase tracking-[.2em] text-black transition hover:bg-[#dedede]"
                >

                    Discover VTB

                    <span>↗</span>

                </a>

            </div>

        </section>

    </main>


    <!-- ====================================== -->
    <!-- FOOTER -->
    <!-- ====================================== -->
<x-footer />


    <!-- ====================================== -->
    <!-- HOMEPAGE INTERACTIONS -->
    <!-- ====================================== -->

    <script>

        document.addEventListener('DOMContentLoaded', () => {

            // SCROLL REVEAL ANIMATIONS

            const revealElements =
                document.querySelectorAll('.vtb-reveal');

            if ('IntersectionObserver' in window) {

                const observer = new IntersectionObserver((entries) => {

                    entries.forEach(entry => {

                        if (entry.isIntersecting) {

                            entry.target.classList.add('is-visible');

                            observer.unobserve(entry.target);

                        }

                    });

                }, {
                    threshold: 0.12
                });

                revealElements.forEach(element => {

                    observer.observe(element);

                });

            } else {

                revealElements.forEach(element => {

                    element.classList.add('is-visible');

                });

            }

        });

    </script>

</body>
</html>
