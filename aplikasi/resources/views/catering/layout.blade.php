<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · PT Idha Boga Pangan Mandiri</title>
    <meta name="theme-color" content="#fff9ec">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/png" href="{{ asset('pwa/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('pwa/icon-192.png') }}">
    <script src="{{ asset('pwa/register.js') }}" defer></script>
    @stack('catering-scripts')
    <style>
        :root {
            color-scheme: light;
            font-family: system-ui, sans-serif;
            --canvas: #fff9ec;
            --surface: #fff;
            --ink: #242215;
            --muted: #514c3c;
            --accent-ink: #614a09;
            --outline: #dfd5ba;
            --focus: #694500;
            background: var(--canvas);
            color: var(--ink);
        }
        body { margin: 0; }
        .skip-link { z-index: 1; position: fixed; inset: .5rem auto auto .5rem; padding: .65rem .9rem; background: var(--surface); border-radius: .45rem; transform: translateY(calc(-100% - 1rem)); }
        .skip-link:focus { transform: none; }
        main { max-width: 28rem; margin: clamp(.5rem, 4vh, 2.5rem) auto; padding: clamp(.65rem, 3vw, 1rem); }
        main.wide { max-width: 56rem; }
        main > section { background: var(--surface); border: 1px solid var(--outline); border-radius: 1rem; padding: clamp(1rem, 4vw, 2rem); box-shadow: 0 12px 32px #392a0712; }
        h1 { margin: .15rem 0 .55rem; font-size: clamp(1.4rem, 5vw, 1.85rem); line-height: 1.18; letter-spacing: -.025em; overflow-wrap: anywhere; }
        p { line-height: 1.55; margin: .4rem 0 1rem; overflow-wrap: anywhere; }
        .brand { display: flex; align-items: center; gap: .5rem; margin: 0 0 1rem; padding-bottom: .65rem; border-bottom: 1px solid var(--outline); color: var(--accent-ink); font-size: .875rem; font-weight: 750; letter-spacing: .04em; }
        .brand::before { content: ''; flex: none; width: .6rem; height: .6rem; border: 1px solid #966b07; border-radius: 50%; background: #f8d66d; }
        label { display: block; margin: .9rem 0 .35rem; font-weight: 600; }
        input, select, textarea, button { box-sizing: border-box; border: 1px solid #827756; border-radius: .45rem; min-height: 2.75rem; padding: .6rem .75rem; font: inherit; }
        input, select, textarea { width: 100%; min-width: 0; background: #fff; color: inherit; }
        textarea { resize: vertical; }
        a { color: var(--accent-ink); text-underline-offset: .15em; }
        button.secondary { background: var(--surface); }
        .password-field { display: flex; align-items: stretch; gap: .5rem; }
        .password-field button { flex: 0 0 7rem; margin: 0; padding-inline: .45rem; }
        .actions { display: flex; flex-wrap: wrap; gap: .5rem; }
        .history { padding-inline-start: 1.3rem; }
        .history > li { padding: .65rem 0; border-bottom: 1px solid #e5decd; }
        button { background: #f8d66d; color: var(--ink); font-weight: 700; cursor: pointer; margin-top: 1rem; }
        button:enabled:hover { border-color: var(--focus); box-shadow: 0 1px 3px #392a0735; }
        button:disabled { background: #f0ede4; color: #595246; border-color: #c2b69d; cursor: not-allowed; }
        :focus-visible { outline: 3px solid var(--focus); outline-offset: 3px; }
        .errors { color: #761d18; background: #fff2ed; border: 1px solid #ebc1b7; border-radius: .5rem; padding: .65rem .75rem .65rem 2rem; }
        .notice { padding: .75rem; background: #fff4cf; border-inline-start: .25rem solid #916b16; border-radius: .4rem; }
        .panel-header, .pagination { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem 1rem; }
        .panel-header button { margin-top: 0; background: #fff; }
        .panel-block { border-top: 1px solid #e5decd; margin-top: 1.25rem; padding-top: 1rem; }
        h2 { margin: .25rem 0 .75rem; font-size: 1.2rem; }
        .fields { display: grid; gap: 0 .75rem; grid-template-columns: minmax(0, 1fr); }
        .order-list { list-style: none; padding: 0; margin: 0 0 1rem; }
        .order-list li { display: flex; justify-content: space-between; flex-wrap: wrap; gap: .25rem 1rem; border-bottom: 1px solid #e5decd; padding: .7rem 0; }
        .order-list p { margin: .15rem 0; }
        .muted { color: var(--muted); }
        .pagination a { color: var(--accent-ink); padding: .35rem 0; }
        .workflow-links { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .5rem; margin-block: 1rem; }
        .workflow-links a { display: flex; align-items: center; min-height: 2.75rem; box-sizing: border-box; padding: .55rem .75rem; border: 1px solid var(--outline); border-radius: .45rem; background: var(--canvas); font-weight: 650; }
        .workflow-links a:hover { border-color: var(--focus); }
        .status-pill { display: inline-flex; align-items: center; margin-bottom: .45rem; border: 1px solid #c5a34d; border-radius: .35rem; padding: .15rem .5rem; background: #fff4cf; color: #563d07; font-size: .875rem; font-weight: 700; }
        .status-pill--final { color: #21472f; background: #e9f5ea; border-color: #91ae96; }
        .status-pill--danger { color: #761d18; background: #fff2ed; border-color: #ebc1b7; }
        .ledger-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); gap: .65rem; margin: 1rem 0 1.25rem; }
        .ledger-stat { padding: .8rem .9rem; border: 1px solid var(--outline); border-radius: .6rem; background: #fffdf8; }
        .ledger-stat--warn { border-color: #d9a441; background: #fff7e0; }
        .ledger-stat--danger { border-color: #ebc1b7; background: #fff2ed; }
        .ledger-stat--ok { border-color: #8eb393; background: #eef7ef; }
        .ledger-stat-label { display: block; font-size: .84rem; color: var(--muted); font-weight: 600; }
        .ledger-stat-val { display: block; margin-top: .2rem; font-size: clamp(1.1rem, 4vw, 1.35rem); font-weight: 800; font-variant-numeric: tabular-nums; color: var(--ink); }
        .ledger-mandor-grid { list-style: none; padding: 0; margin: .5rem 0 1rem; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: .65rem; }
        .ledger-mandor-card { padding: .8rem .9rem; border: 1px solid var(--outline); border-radius: .6rem; background: #fffdf8; }
        .ledger-mandor-card h3 { margin: 0 0 .35rem; font-size: 1.05rem; }
        .ledger-mandor-card p { margin: .2rem 0; font-size: .94rem; }
        .ledger-cards { list-style: none; padding: 0; margin: .75rem 0 1rem; display: grid; gap: .8rem; }
        .ledger-card { padding: .95rem 1rem; border: 1px solid var(--outline); border-inline-start: .3rem solid #916b16; border-radius: .65rem; background: #fffdf8; }
        .ledger-card--paid { border-color: #9ec0a3; border-inline-start-color: #2d6a4f; background: #f8fcf8; }
        .ledger-card--overdue { border-color: #e2b4ab; border-inline-start-color: #9b2226; background: #fffaf8; }
        .ledger-card-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .45rem 1rem; margin-bottom: .45rem; }
        .ledger-card-head h3 { margin: 0; font-size: 1.1rem; }
        .ledger-card-meta { display: flex; flex-wrap: wrap; gap: .35rem 1.25rem; margin: .35rem 0 .65rem; font-size: .95rem; font-variant-numeric: tabular-nums; }
        .ledger-card-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .65rem 1rem; }
        .ledger-pill-row { display: flex; flex-wrap: wrap; gap: .35rem; align-items: center; }
        .ledger-pill-row .status-pill { margin-bottom: 0; }
        .key-value { font-size: clamp(1rem, 4.8vw, 1.3rem); font-variant-numeric: tabular-nums; }
        .package-cards { list-style: none; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15.5rem), 1fr)); gap: .85rem; padding: 0; }
        .package-cards > li { display: flex; flex-direction: column; min-width: 0; padding: .85rem; border: 1px solid var(--outline); border-radius: .65rem; background: #fffdf8; }
        .package-card-footer { margin-top: auto; padding-top: .35rem; }
        .package-cards p { margin: .3rem 0 .5rem; }
        .package-photo { display: block; width: 100%; aspect-ratio: 16 / 10; object-fit: contain; border-radius: .4rem; background: #f2ead8; margin-bottom: .65rem; }
        .package-photo--thumb { max-width: 12rem; }
        .photo-remove { display: flex; gap: .5rem; align-items: center; margin: 0 0 .5rem; min-height: 2.75rem; }
        .photo-remove input { width: 1.15rem; min-height: 1.15rem; accent-color: #72530f; }
        .recap-filters { display: flex; flex-wrap: wrap; gap: .85rem 1.5rem; padding: .8rem; background: #fffaf0; border: 1px solid var(--outline); border-radius: .65rem; }
        .recap-date { display: flex; flex-wrap: wrap; gap: .45rem; align-items: end; }
        .recap-date label, .recap-filter-group p { margin: 0 0 .35rem; font-weight: 650; }
        .recap-date button { margin: 0; }
        .package-slot-filters > p { flex-basis: 100%; margin: 0; }
        #package-slot-help { color: var(--muted); font-size: .94rem; }
        .order-confirmation { background: #fff6df; border: 1px solid var(--outline); border-radius: .5rem; margin: 1rem 0 0; padding: .65rem .75rem; }
        .package-slot-filters .slot-warning { box-sizing: border-box; }
        .recap-filter-group a { display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box; min-height: 2.75rem; margin: 0 .2rem .2rem 0; border: 1px solid #827756; padding: .5rem .7rem; border-radius: .35rem; background: #fff; text-decoration: none; }
        .recap-filter-group a[aria-current=true] { background: #f8d66d; font-weight: 750; color: var(--ink); }
        .recap-slot { border: 1px solid var(--outline); border-radius: .6rem; background: #fffdf8; margin-top: .65rem; padding: .85rem; }
        .recap-slot h3 { margin: 0 0 .45rem; }
        .recap-slot p:last-child { margin-bottom: 0; }
        .recap-slot form button { margin: 0; }
        .kitchen-banner { display: flex; align-items: center; justify-content: space-between; gap: .7rem; padding: clamp(.9rem, 3vw, 1.6rem); border: 1px solid #d1dbb9; border-radius: .8rem; background: #f1f4e7; }
        .kitchen-banner > div { min-width: 0; }
        .kitchen-banner p { margin: .25rem 0 0; }
        .kitchen-banner .kitchen-kicker { margin: 0 0 .3rem; color: #365736; font-weight: 750; font-size: .75rem; letter-spacing: .09em; }
        .kitchen-mark { flex: none; width: clamp(3.5rem, 14vw, 8rem); height: auto; }
        .kitchen-entry { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .7rem 1.25rem; margin: 1rem 0 1.35rem; padding: 1rem; border: 1px solid var(--outline); border-radius: .7rem; background: #fffaf0; }
        .kitchen-entry h2, .kitchen-entry h3, .kitchen-entry p { margin: 0; }
        .kitchen-button { display: inline-flex; gap: .6rem; align-items: center; box-sizing: border-box; min-height: 2.75rem; padding: .6rem .8rem; background: #315036; color: #fff; border-radius: .4rem; font-weight: 700; text-decoration: none; }
        .kitchen-button:hover { text-decoration: underline; }
        .kitchen-guide { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: .65rem; }
        .kitchen-guide > div { border: 1px solid var(--outline); border-radius: .6rem; padding: .8rem; }
        .kitchen-guide p { margin: 0; }
        .kitchen-exit { margin-top: 1rem; padding-top: .85rem; border-top: 1px solid var(--outline); }
        .kitchen-exit button { margin: 0; }
        .kitchen-filters { margin-top: 1rem; }
        .kitchen-slot-label { font-weight: 700; margin: 1rem 0 .4rem; }
        .kitchen-result { border: 1px solid #e0cb92; border-inline-start: .3rem solid #966f25; border-radius: .65rem; padding: clamp(.75rem, 3vw, 1.15rem); background: #fffdf8; }
        .kitchen-result--final { border-color: #aec3a4; border-inline-start-color: #456b47; background: #f9fbf5; }
        .kitchen-total { padding: .65rem .8rem; border-radius: .4rem; background: #fff1c9; }
        .kitchen-result--final .kitchen-total { background: #e8f2e3; color: #294c31; }
        .kitchen-result p:last-child { margin-bottom: 0; }
        .kitchen-notice-ok { background: #e9f5ea; border-inline-start-color: #2d6a4f; color: #1b4332; }
        .kitchen-jump { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem; margin-top: .75rem; }
        .kitchen-slot-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; margin: 1rem 0 .45rem; }
        .kitchen-slot-bar .kitchen-slot-label { margin: 0; }
        .kitchen-slot-bar button { margin: 0; }
        .kitchen-result-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .75rem 1rem; margin-bottom: .75rem; }
        .kitchen-result-head h2 { margin: .25rem 0 .2rem; }
        .kitchen-result-head .kitchen-total { margin: 0; }
        .kitchen-action-card { margin: .85rem 0 1.2rem; padding: .95rem; border: 1px solid #b5cbad; border-radius: .65rem; background: #ffffff; }
        .kitchen-stepper { list-style: none; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); gap: .5rem; padding: 0; margin: 0 0 .85rem; }
        .kitchen-stepper li { display: flex; align-items: center; gap: .5rem; padding: .45rem .65rem; border: 1px solid var(--outline); border-radius: .45rem; background: #faf7ef; font-size: .92rem; color: var(--muted); }
        .kitchen-stepper li span { display: inline-flex; align-items: center; justify-content: center; width: 1.45rem; height: 1.45rem; border-radius: 50%; background: #e3dac4; color: var(--ink); font-weight: 750; font-size: .82rem; flex: none; }
        .kitchen-stepper li.is-current { border-color: #c5a34d; background: #fff6db; color: var(--ink); font-weight: 700; }
        .kitchen-stepper li.is-current span { background: #f5c84c; }
        .kitchen-stepper li.is-done { border-color: #8eb393; background: #e9f5ea; color: #1b4332; font-weight: 700; }
        .kitchen-stepper li.is-done span { background: #1e462a; color: #fff; }
        .kitchen-next-step { margin: 0 0 .7rem; }
        .kitchen-action-form button { margin-top: .2rem; }
        .kitchen-cta { background: #1e462a; color: #fff; border-color: #1e462a; padding-inline: 1.15rem; }
        .kitchen-cta:enabled:hover { background: #2d6a4f; border-color: #1e462a; }
        .kitchen-note-label { margin-top: .25rem; font-size: .92rem; }
        .kitchen-ready-row { display: flex; flex-wrap: wrap; gap: .5rem; align-items: stretch; }
        .kitchen-ready-row input { flex: 1 1 15rem; }
        .kitchen-ready-row button { margin: 0; flex: 0 0 auto; }
        .kitchen-ready-banner { padding: .75rem .9rem; border-radius: .5rem; background: #e9f5ea; border: 1px solid #95ba9b; color: #1b4332; }
        .kitchen-ready-banner p { margin: 0 0 .25rem; }
        .kitchen-menu-grid { list-style: none; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: .85rem; padding: 0; margin: .5rem 0 1rem; }
        .kitchen-menu-card { display: flex; flex-direction: column; overflow: hidden; border: 1px solid var(--outline); border-radius: .65rem; background: #fff; }
        .kitchen-menu-media { position: relative; background: #f2ead8; }
        .kitchen-menu-photo { display: block; width: 100%; aspect-ratio: 16 / 10; object-fit: cover; }
        .kitchen-menu-placeholder { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .3rem; aspect-ratio: 16 / 10; color: var(--muted); font-size: .88rem; }
        .kitchen-portion-badge { position: absolute; right: .55rem; bottom: .55rem; padding: .28rem .65rem; border-radius: .4rem; background: #1e462a; color: #fff; font-weight: 800; font-size: 1rem; box-shadow: 0 3px 10px #00000038; }
        .kitchen-menu-body { padding: .75rem .85rem; }
        .kitchen-menu-title { margin: 0 0 .3rem; }
        .kitchen-menu-contents { margin: 0; color: var(--muted); font-size: .95rem; }
        .kitchen-ref-box { margin-top: 1rem; padding: .85rem; border: 1px dashed #c8b88a; border-radius: .6rem; background: #fffdf5; }
        .kitchen-ref-box h4 { margin: 0 0 .35rem; }
        .kitchen-packing-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; margin-top: 1.15rem; }
        .kitchen-packing-head h3 { margin: 0; }
        .kitchen-packing-list { list-style: none; padding: 0; margin: .6rem 0 1rem; display: grid; gap: .65rem; }
        .kitchen-packing-item { padding: .8rem .9rem; border: 1px solid var(--outline); border-radius: .6rem; background: #fff; transition: background-color .15s ease, border-color .15s ease; }
        .kitchen-packing-item.is-packed { background: #eff7f0; border-color: #8eb393; }
        .kitchen-pack-toggle { display: flex; align-items: flex-start; gap: .65rem; margin: 0; cursor: pointer; }
        .kitchen-pack-toggle input { width: 1.35rem; height: 1.35rem; min-height: 1.35rem; margin-top: .12rem; flex: none; accent-color: #1e462a; }
        .kitchen-pack-title { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .25rem .85rem; width: 100%; }
        .kitchen-pack-meta { color: var(--muted); font-weight: 500; }
        .kitchen-pack-lines { list-style: none; padding: 0; margin: .65rem 0 0 2rem; display: grid; gap: .5rem; }
        .kitchen-pack-lines li { display: flex; align-items: center; gap: .65rem; padding-top: .45rem; border-top: 1px solid #ede6d6; }
        .kitchen-pack-thumb { width: 3.4rem; height: 2.5rem; object-fit: cover; border-radius: .35rem; background: #f2ead8; flex: none; }
        .kitchen-pack-empty { margin: .45rem 0 0 2rem; font-size: .94rem; }
        .kitchen-schedule-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .65rem; }
        .kitchen-schedule-card { display: flex; flex-direction: column; gap: .2rem; padding: .8rem; border: 1px solid var(--outline); border-radius: .6rem; background: #fffdf8; text-decoration: none; color: var(--ink); }
        .kitchen-schedule-card:hover { border-color: var(--focus); }
        .kitchen-schedule-card--waiting { border-color: #8eb393; background: #f3f9f2; }
        .kitchen-schedule-card--cooking { border-color: #c5a34d; background: #fff8e2; }
        .kitchen-schedule-card--ready { border-color: #6b9a75; background: #e9f5ea; }
        .courier-banner { padding: clamp(.95rem, 3vw, 1.5rem); border: 1px solid #e3c18c; border-radius: .8rem; background: linear-gradient(125deg, #fff4dc, #fffaf0); }
        .courier-banner-main { display: flex; align-items: center; justify-content: space-between; gap: .85rem; }
        .courier-banner-main > div { min-width: 0; }
        .courier-banner-main p { margin: .25rem 0 0; }
        .courier-kicker { margin: 0 0 .3rem; color: #8a4b08; font-weight: 750; font-size: .75rem; letter-spacing: .1em; }
        .courier-mark { flex: none; width: clamp(4rem, 14vw, 6.2rem); height: auto; }
        .courier-banner-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; margin-top: .9rem; padding-top: .75rem; border-top: 1px solid #ead5b0; }
        .courier-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .65rem; margin-top: 1rem; }
        .courier-stat { padding: .75rem .85rem; border: 1px solid var(--outline); border-radius: .6rem; background: #fffdf8; text-align: center; }
        .courier-stat-num { display: block; font-size: clamp(1.35rem, 4.5vw, 1.85rem); font-weight: 800; line-height: 1.1; font-variant-numeric: tabular-nums; }
        .courier-stat-label { display: block; margin-top: .2rem; font-size: .88rem; color: var(--muted); font-weight: 600; }
        .courier-stat--pending { border-color: #d9a441; background: #fff7e0; color: #614006; }
        .courier-stat--supplement { border-color: #d97757; background: #fff3ed; color: #7c2d12; }
        .courier-stat--done { border-color: #8eb393; background: #eef7ef; color: #1b4332; }
        .courier-empty { padding: 1rem 1.1rem; border: 1px dashed #c8b88a; border-radius: .65rem; background: #fffdf6; }
        .courier-cards { list-style: none; padding: 0; margin: .75rem 0 1rem; display: grid; gap: .9rem; }
        .courier-card { padding: 1rem; border: 1px solid #d7c7a0; border-inline-start: .3rem solid #9b5c14; border-radius: .65rem; background: #fffdf8; }
        .courier-card--done { border-color: #9ec0a3; border-inline-start-color: #2d6a4f; background: #f8fcf8; }
        .courier-card--supplement { border-color: #e3a787; border-inline-start-color: #c2410c; background: #fffaf6; }
        .courier-card-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .5rem 1rem; margin-bottom: .5rem; }
        .courier-card-head h3 { margin: .15rem 0 .2rem; font-size: 1.15rem; }
        .courier-qty-pill { margin: 0; padding: .4rem .65rem; border-radius: .45rem; background: #fff3d1; color: var(--ink); font-size: .92rem; }
        .courier-receipt-summary { padding: .65rem .8rem; border-radius: .45rem; background: #e9f5ea; border: 1px solid #a3c4a8; color: #1b4332; margin-top: .5rem; }
        .courier-form { margin-top: .75rem; padding: .85rem; border: 1px solid var(--outline); border-radius: .55rem; background: #fff; }
        .courier-form label:first-of-type { margin-top: 0; }
        @media print {
            .no-print, .brand, .skip-link { display: none !important; }
            main { max-width: none; margin: 0; padding: 0; }
            main > section { border: 0; box-shadow: none; padding: 0; }
            .kitchen-result, .kitchen-menu-card, .kitchen-packing-item { break-inside: avoid; }
        }
        .destination-fields { min-width: 0; margin: 1rem 0 0; border: 1px solid var(--outline); border-radius: .6rem; padding: .25rem .75rem .8rem; background: #fffdf8; }
        .destination-fields legend { padding-inline: .35rem; font-weight: 750; }
        .destination-fields .muted { margin: .3rem 0 0; }
        .serlok-box { margin-top: .85rem; padding: .75rem; border: 1px solid #d5e2da; border-radius: .55rem; background: #f6faf7; }
        .serlok-heading { margin: 0 0 .5rem; font-weight: 700; color: #1b4332; }
        .serlok-actions { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
        .serlok-actions button { margin-top: 0; }
        .serlok-gps-btn { background: #1b4332; color: #fff; border-color: #1b4332; }
        .serlok-gps-btn:enabled:hover { background: #2d6a4f; border-color: #1b4332; }
        .serlok-status { margin: .55rem 0 0; padding: .45rem .65rem; border-radius: .4rem; font-size: .92rem; background: #e8f5e9; color: #1b4332; border: 1px solid #b7e4c7; }
        .serlok-status[data-error="1"] { background: #fff2ed; color: #761d18; border-color: #ebc1b7; }
        .serlok-map-wrap { margin-top: .65rem; }
        .serlok-viewport { position: relative; width: 100%; height: 16.5rem; overflow: hidden; border: 1px solid #827756; border-radius: .5rem; background: #e8eef0; cursor: crosshair; touch-action: none; user-select: none; }
        .serlok-tiles { position: absolute; inset: 0; pointer-events: none; }
        .serlok-tiles img { position: absolute; display: block; pointer-events: none; }
        .serlok-pin { position: absolute; width: 1.4rem; height: 1.4rem; margin: -1.4rem 0 0 -.7rem; border-radius: 50% 50% 50% 0; transform: rotate(-45deg); background: #c83e2b; border: 2px solid #fff; box-shadow: 0 3px 8px #00000055; pointer-events: none; z-index: 3; }
        .serlok-pin::after { content: ''; position: absolute; inset: .32rem; border-radius: 50%; background: #fff; }
        .serlok-zoom { position: absolute; top: .5rem; right: .5rem; z-index: 4; display: flex; flex-direction: column; gap: .25rem; }
        .serlok-zoom button { margin: 0; width: 2.35rem; min-height: 2.35rem; padding: 0; font-size: 1.15rem; line-height: 1; background: #fff; }
        .serlok-hint { font-size: .88rem; }
        .destination-summary { margin-block: .65rem; padding: .6rem .75rem; border: 1px solid #bdd0af; border-radius: .55rem; background: #f3f8ed; }
        .destination-summary p { margin: 0 0 .5rem; }
        .destination-action { display: inline-flex; align-items: center; gap: .35rem; min-height: 2.75rem; max-width: 100%; padding: .35rem .65rem; background: #fff; border: 1px solid #64815a; border-radius: .35rem; color: #294832; font-weight: 650; }
        input[type=file] { padding: .35rem; }
        .admin-overview { padding: clamp(1rem, 3vw, 1.55rem); border: 1px solid #e5d398; border-radius: .75rem; background: linear-gradient(115deg, #fff0c4, #fff8e9); }
        .admin-overview p { margin-bottom: 0; }
        .admin-overview .admin-kicker { margin: 0 0 .35rem; color: #664506; letter-spacing: .12em; font-size: .75rem; font-weight: 750; }
        .admin-menu { margin-block: 1.35rem; }
        .admin-menu-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14.5rem), 1fr)); gap: .65rem; }
        .admin-menu-link { display: flex; gap: .65rem; align-items: center; padding: .75rem; min-width: 0; border: 1px solid var(--outline); border-radius: .6rem; background: #fffdf8; color: var(--ink); text-decoration: none; }
        .admin-menu-link[data-primary] { border-color: #c9a653; background: #fff5d9; }
        .admin-menu-link:hover, .admin-menu-link:focus-visible { border-color: var(--focus); }
        .admin-menu-link:hover strong, .admin-menu-link:focus-visible strong { text-decoration: underline; }
        .admin-menu-link small { display: block; margin-top: .25rem; color: var(--muted); }
        .admin-menu-icon { flex: none; box-sizing: border-box; padding: .45rem; border-radius: .55rem; background: #faedc7; color: #694500; }
        summary { min-height: 2.75rem; align-content: center; color: var(--accent-ink); font-weight: 650; cursor: pointer; }
        @media (min-width: 42rem) { .fields { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    </style>
</head>
<body>
<a class="skip-link" href="#konten">Lewati ke isi utama</a>
<main id="konten" tabindex="-1" class="@yield('main-class')">
    <section>
        <p class="brand">PT Idha Boga Pangan Mandiri</p>
        @yield('content')
    </section>
</main>
</body>
</html>
