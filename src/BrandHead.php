<?php

namespace Tey\Kit;

use Illuminate\Support\HtmlString;
use Illuminate\View\Component;

/**
 * `<x-kit::brand />`, for the layout head: the favicon set `kit:brand` makes (SVG, the ICO with `sizes="32x32"` and the touch
 * icon), the theme colour and the social image. Never the framework's default favicon. It also draws a spinner in the brand's
 * primary colour inside Inertia's empty root (`#app:empty`) while the app's JavaScript loads (LOADING_CSS).
 */
final class BrandHead extends Component
{
    /**
     * A cold load before Vue mounts: Inertia's `<div id="app">` is empty, so the page would be blank. A ring centred in the viewport fades in after 0.3s, so an
     * app that mounts sooner never paints it, and spins (a still ring under `prefers-reduced-motion`). CSS only: it goes the moment Vue renders into the root.
     * Fixed and drawn by a pseudo-element with no text, it moves nothing on the page and gives a screen reader nothing to read.
     */
    public const LOADING_CSS = '#app:empty::after{content:"";position:fixed;inset:0;margin:auto;box-sizing:border-box;width:2rem;height:2rem;border-radius:9999px;border:3px solid color-mix(in oklab,var(--primary,#71717a) 20%,transparent);border-top-color:var(--primary,#71717a);opacity:0;animation:kit-boot-show .15s .3s forwards,kit-boot-spin .8s linear infinite}'
        .'@keyframes kit-boot-show{to{opacity:1}}@keyframes kit-boot-spin{to{transform:rotate(360deg)}}'
        .'@media (prefers-reduced-motion:reduce){#app:empty::after{animation:kit-boot-show .15s .3s forwards}}';

    /** @param  bool  $icons  false when the layout links the icons itself (the host's preflight reads its root layout for an icon link) */
    public function __construct(public bool $icons = true) {}

    public function render(): HtmlString
    {
        $name = e(Brand::name());
        $accent = e(Brand::accent());
        $links = [
            ...($this->icons ? [
                '<link rel="icon" href="'.e(asset('favicon.svg')).'" type="image/svg+xml">',
                '<link rel="icon" href="'.e(asset('favicon.ico')).'" sizes="32x32">',
                '<link rel="apple-touch-icon" href="'.e(asset('apple-touch-icon.png')).'">',
            ] : []),
            '<meta name="theme-color" content="'.$accent.'">',
            '<meta property="og:site_name" content="'.$name.'">',
            '<meta property="og:image" content="'.e(asset('og-image.png')).'">',
            '<meta property="og:image:width" content="1200">',
            '<meta property="og:image:height" content="630">',
        ];

        // The colours in force: the configured brand, or the preset the local switch chose. A configured accent becomes the app's `brand` colour scale and the
        // semantic tokens (`--primary`, `--ring`, the nav marker); the neutral default leaves the theme's own zinc alone.
        $tokens = Brand::tokens(Brand::activePreset());
        $accent = e($tokens['accent']);
        $links[$this->icons ? 3 : 0] = '<meta name="theme-color" content="'.$accent.'">';
        if (Brand::css($tokens) !== '') {
            $links[] = '<style>'.Brand::css($tokens).'</style>';
        }
        if ($tokens['accent'] !== Brand::NEUTRAL_ACCENT) {
            $links[] = '<style>:root{--color-brand-50:color-mix(in oklab,'.$accent.' 8%,white);--color-brand-100:color-mix(in oklab,'.$accent.' 16%,white);--color-brand-200:color-mix(in oklab,'.$accent.' 30%,white);--color-brand-300:color-mix(in oklab,'.$accent.' 50%,white);--color-brand-400:color-mix(in oklab,'.$accent.' 75%,white);--color-brand-500:color-mix(in oklab,'.$accent.' 90%,white);--color-brand-600:'.$accent.';--color-brand-700:color-mix(in oklab,'.$accent.' 85%,black);--color-brand-800:color-mix(in oklab,'.$accent.' 70%,black);--color-brand-900:color-mix(in oklab,'.$accent.' 55%,black);--color-brand-950:color-mix(in oklab,'.$accent.' 40%,black)}</style>';
        }

        $links[] = '<style>'.self::LOADING_CSS.'</style>';

        return new HtmlString(implode("\n", $links));
    }
}
