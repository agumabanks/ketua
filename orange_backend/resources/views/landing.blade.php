@php($playStoreUrl = 'https://play.google.com/store/apps/details?id=com.sanyu.ketua')
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f8f8f5">
    <title>KETUA — A little hello. A meaningful connection.</title>
    <meta name="description" content="A space to discover people, share your world, and start a meaningful conversation. Meet. Vibe. Connect. Download KETUA on Google Play. For adults 18+.">
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="KETUA">
    <meta property="og:title" content="KETUA — A little hello. A meaningful connection.">
    <meta property="og:description" content="Discover people. Share your world. See where a conversation takes you. Meet. Vibe. Connect.">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ asset('asset/landing/app-icon.png') }}">
    <link rel="icon" type="image/png" href="{{ asset('asset/landing/app-icon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('asset/landing/app-icon.png') }}">
    <link rel="preload" href="{{ asset('asset/font/scandia/Scandia-Regular.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('asset/landing/instrument-serif.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('asset/landing/landing.css') }}?v=20261203-2">
    <script src="{{ asset('asset/landing/landing.js') }}?v=20261203" defer></script>
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <svg class="icon-library" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <symbol id="icon-play" viewBox="0 0 24 26">
            <path fill="#00d0ff" d="M1 1.2v23.6L13 13z"/>
            <path fill="#30d17b" d="m1 1.2 15.3 8.6L13 13z"/>
            <path fill="#ff4155" d="M1 24.8 16.3 16.2 13 13z"/>
            <path fill="#ffce00" d="m16.3 9.8 5 2.8c.4.2.4.6 0 .8l-5 2.8L13 13z"/>
        </symbol>
        <symbol id="icon-discover" viewBox="0 0 32 32">
            <circle cx="16" cy="16" r="11"/><path d="m20.5 11.5-2.7 6.3-6.3 2.7 2.7-6.3z"/>
        </symbol>
        <symbol id="icon-moments" viewBox="0 0 32 32">
            <rect x="5" y="7" width="22" height="20" rx="3"/><path d="m6 22 6-7 6 6 4-4 5 5M10 3h12"/><circle cx="21.5" cy="12.5" r="1"/>
        </symbol>
        <symbol id="icon-conversation" viewBox="0 0 32 32">
            <path d="M27 15.5C27 21.3 22.1 26 16 26c-1.6 0-3.1-.3-4.5-.9L5 27l1.8-6A10.1 10.1 0 0 1 5 15.5C5 9.7 9.9 5 16 5s11 4.7 11 10.5Z"/><path d="M11 13h10M11 18h6"/>
        </symbol>
        <symbol id="icon-shield" viewBox="0 0 32 32">
            <path d="m16 3 10 4v8c0 6-4 10-10 14C10 25 6 21 6 15V7z"/><path d="m11 15 3.5 3.5L21 12"/>
        </symbol>
    </svg>

    <header class="site-header">
        <div class="container header-inner">
            <a class="brand" href="{{ url('/') }}" aria-label="Ketua home">KETUA<span class="brand-period">.</span></a>
            <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="main-nav" hidden>
                <span class="menu-label">Menu</span><span class="menu-lines" aria-hidden="true"></span>
            </button>
            <nav class="main-nav" id="main-nav" aria-label="Main navigation">
                <a href="#experience">The experience</a>
                <a href="#your-space">Your space</a>
                <a class="button button-small" href="{{ $playStoreUrl }}">Get the app <svg aria-hidden="true"><use href="#icon-play"/></svg></a>
            </nav>
        </div>
    </header>

    <main id="main">
        <section class="hero container" aria-labelledby="hero-title">
            <div class="hero-copy">
                <p class="eyebrow"><span class="eyebrow-line" aria-hidden="true"></span>Meet. Vibe. Connect.</p>
                <h1 id="hero-title">A little hello.<br>A meaningful<br><em>connection.</em></h1>
                <p class="hero-description">There’s a world of people worth knowing.<br class="desktop-break"> Discover them. Share your world. Be yourself.</p>
                <div class="hero-actions">
                    <a class="store-button" href="{{ $playStoreUrl }}" aria-label="Get KETUA on Google Play">
                        <svg aria-hidden="true"><use href="#icon-play"/></svg>
                        <span><span class="store-caption">GET IT ON</span><span class="store-name">Google Play</span></span>
                    </a>
                    <a class="text-link" href="#experience">Discover Ketua</a>
                </div>
                <p class="availability">Made for Android. For adults 18+.</p>
            </div>
            <div class="hero-visual">
                <div class="portrait portrait-main">
                    <img src="{{ asset('asset/landing/connection.webp') }}" alt="A woman sharing a warm, spontaneous smile" width="900" height="1350" fetchpriority="high">
                    <div class="portrait-caption"><span>COME AS YOU ARE</span><p>Be seen.<br>Be yourself.</p></div>
                </div>
                <div class="portrait portrait-detail">
                    <img src="{{ asset('asset/landing/moment.webp') }}" alt="A candid moment of laughter" width="560" height="840">
                </div>
                <div class="visual-signature" aria-hidden="true">a little more human.</div>
                <p class="visual-note">Real moments. New possibilities.</p>
            </div>
        </section>

        <div class="brand-note container" aria-label="Our philosophy">
            <span>A SPACE FOR CONNECTION</span>
            <p>Less noise. <em>More possibility.</em></p>
            <span>BY SANAA</span>
        </div>

        <section class="experience container" id="experience" aria-labelledby="experience-title">
            <div class="section-heading">
                <p class="eyebrow">The Ketua experience</p>
                <h2 id="experience-title">Life is better<br>with <em>connection.</em></h2>
                <p>A new perspective. A shared interest. A conversation that stays with you. Make room for the people you haven’t met yet.</p>
            </div>
            <div class="feature-grid">
                <article class="feature">
                    <svg class="line-icon" aria-hidden="true"><use href="#icon-discover"/></svg>
                    <h3>Find your kind of people.</h3>
                    <p>Explore profiles and set your discovery preferences. Find someone who sparks your curiosity.</p>
                    <span class="feature-label">DISCOVER</span>
                </article>
                <article class="feature">
                    <svg class="line-icon" aria-hidden="true"><use href="#icon-moments"/></svg>
                    <h3>Let your world show.</h3>
                    <p>Share photos, videos, and the little moments that make you, you. Get to know people beyond a profile.</p>
                    <span class="feature-label">SHARE</span>
                </article>
                <article class="feature">
                    <svg class="line-icon" aria-hidden="true"><use href="#icon-conversation"/></svg>
                    <h3>See where hello takes you.</h3>
                    <p>Start a conversation. Find common ground. Take the time to build a connection at your own pace.</p>
                    <span class="feature-label">CONNECT</span>
                </article>
            </div>
        </section>

        <section class="your-space" id="your-space" aria-labelledby="space-title">
            <div class="container space-inner">
                <div class="space-intro">
                    <svg class="line-icon" aria-hidden="true"><use href="#icon-shield"/></svg>
                    <p class="eyebrow">Your space. Your pace.</p>
                    <h2 id="space-title">Connection begins<br>with <em>feeling comfortable.</em></h2>
                    <p>You decide what you share and who you connect with. Your boundaries belong here, too.</p>
                    <a class="text-link" href="{{ route('csae') }}">Our safety standards</a>
                </div>
                <div class="space-details">
                    <div><h3>You’re in control.</h3><p>Manage your profile, privacy preferences, and discovery settings in the app.</p></div>
                    <div><h3>Your boundaries matter.</h3><p>Use reporting and blocking tools when an interaction doesn’t feel right.</p></div>
                    <div><h3>A space for adults.</h3><p>Ketua is for people aged 18 and over. Respect is part of every connection.</p></div>
                    <a class="text-link" href="{{ route('privacypolicy') }}">Read our privacy policy</a>
                </div>
            </div>
        </section>

        <section class="download container" id="download" aria-labelledby="download-title">
            <img class="app-icon" src="{{ asset('asset/landing/app-icon.png') }}" alt="" width="64" height="64">
            <p class="eyebrow">Your next chapter</p>
            <h2 id="download-title">It starts with <em>hello.</em></h2>
            <p>A new connection could be closer than you think.</p>
            <a class="store-button" href="{{ $playStoreUrl }}" aria-label="Download KETUA on Google Play">
                <svg aria-hidden="true"><use href="#icon-play"/></svg>
                <span><span class="store-caption">GET IT ON</span><span class="store-name">Google Play</span></span>
            </a>
            <p class="download-note">Free to download · Android · 18+</p>
            <p class="install-note">Prefer a direct download? <a href="{{ $downloadUrl }}">Download the Android APK</a></p>
        </section>
    </main>

    <footer class="site-footer">
        <div class="container">
            <div class="footer-main">
                <div><a class="brand" href="{{ url('/') }}" aria-label="Ketua home">KETUA<span class="brand-period">.</span></a><p>Meet. Vibe. Connect.</p></div>
                <nav class="footer-links" aria-label="Legal and support">
                    <a href="{{ route('privacypolicy') }}">Privacy</a>
                    <a href="{{ route('termsOfUse') }}">Terms</a>
                    <a href="{{ route('csae') }}">Safety</a>
                    <a href="{{ route('dataDeletion.create') }}">Delete my data</a>
                    <a href="mailto:info@sanaa.co">Contact</a>
                </nav>
            </div>
            <div class="footer-bottom"><p>© {{ date('Y') }} KETUA. All rights reserved.</p><p>A little more human. <span>By Sanaa.</span></p></div>
        </div>
    </footer>
</body>
</html>
