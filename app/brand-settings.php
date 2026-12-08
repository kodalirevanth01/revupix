<?php
declare(strict_types=1);
require_once __DIR__.'/brand-copy.php';

// This reader is shared with the embedded studio, which uses a separate bootstrap.
const SITE_BRAND_KEY = 'site_identity';
const SITE_BRAND_LOGOS = [
    'website'=>'assets/revupix/wordmark.png', 'studio'=>'assets/revupix/wordmark.png',
    'icon'=>'assets/revupix/icon.png', 'demo'=>'assets/field-study.webp', 'social'=>'assets/revupix/social.png',
];
const SITE_BRAND_PHOTOS = ['demo','social'];
const SITE_BRAND_COLORS = [
    'background'=>'#0C0815','surface'=>'#1D152C','text'=>'#F8F5FF',
    'primary'=>'#670FF2','secondary'=>'#ED6795','accent'=>'#FEAC43',
];
const SITE_BRAND_FONTS = ['body'=>'archivo','heading'=>'archivo','accent'=>'allura'];
const SITE_BRAND_FONT_CHOICES = [
    'archivo'=>['Archivo','Archivo, Arial, sans-serif'],
    'allura'=>['Allura','Allura, "Segoe Script", cursive'],
    'system'=>['System sans serif','system-ui, "Segoe UI", sans-serif'],
    'arial'=>['Arial','Arial, Helvetica, sans-serif'],
    'georgia'=>['Georgia','Georgia, "Times New Roman", serif'],
    'mono'=>['System monospace','ui-monospace, Consolas, monospace'],
];

function brand_config(bool $refresh=false): array {
    static $result;
    if ($result !== null && !$refresh) return $result;
    $stored = function_exists('platform_setting') ? platform_setting(SITE_BRAND_KEY,[]) : setting(SITE_BRAND_KEY,[]);
    if (!is_array($stored)) $stored = [];
    $copy = array_map(static fn(array $field): string => $field['default'], brand_copy_fields());
    $result = [
        'name'=>$stored['name'] ?? 'Revupix', 'revision'=>$stored['revision'] ?? 'kit-1',
        'colors'=>array_replace(SITE_BRAND_COLORS, array_intersect_key($stored['colors'] ?? [], SITE_BRAND_COLORS)),
        'fonts'=>array_replace(SITE_BRAND_FONTS, array_intersect_key($stored['fonts'] ?? [], SITE_BRAND_FONTS)),
        'copy'=>array_replace($copy, array_intersect_key($stored['copy'] ?? [], $copy)),
        'logos'=>array_replace(array_fill_keys(array_keys(SITE_BRAND_LOGOS), null), $stored['logos'] ?? []),
    ];
    return $result;
}

function brand_logo_url(string $slot, string $base=''): string {
    if (!isset(SITE_BRAND_LOGOS[$slot])) throw new InvalidArgumentException('Unknown logo slot.');
    $hash = brand_config()['logos'][$slot];
    return $base.($hash ? 'brand-logo.php?slot='.$slot.'&v='.rawurlencode($hash) : SITE_BRAND_LOGOS[$slot]);
}

function brand_public_identity(): array {
    $brand = brand_config();
    $logos = [];
    foreach (SITE_BRAND_LOGOS as $slot => $_) $logos[$slot] = brand_logo_url($slot);
    return ['name'=>$brand['name'], 'revision'=>$brand['revision'], 'logos'=>$logos, 'attribution'=>'By Revuteck'];
}

function brand_head(string $base=''): void {
    $brand = brand_config();
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<link rel="stylesheet" data-brand-theme href="'.$escape($base.'brand-theme.php?v='.$brand['revision']).'">'."\n";
    echo '<link rel="icon" type="image/png" data-brand-icon href="'.$escape(brand_logo_url('icon',$base)).'">'."\n";
    echo '<meta name="theme-color" content="'.$escape($brand['colors']['background']).'">'."\n";
    // R01 UI contrast: legacy palette fallback; explicit SaaS themes take precedence.
    $rxUiSurface = $brand['colors']['surface'] ?? '#1D152C';
    if (!is_string($rxUiSurface) || !preg_match('/^#[a-f0-9]{6}$/iD', $rxUiSurface)) $rxUiSurface = '#1D152C';
    $rxUiScheme = brand_luminance($rxUiSurface) < 0.179 ? 'dark' : 'light';
    echo '<meta name="revupix-ui-scheme" content="'.$rxUiScheme.'">'."\n";
    $theme=setting('saas_theme',$rxUiScheme==='dark'?'midnight':'paper');
    if(!in_array($theme,['paper','ivory','midnight'],true))$theme='midnight';
    echo '<meta name="revupix-default-theme" content="'.$escape($theme).'">'."\n";
    echo '<link rel="stylesheet" href="'.$escape($base.'assets/saas-themes.css?v=20261208-r03.1').'">'."\n";
    echo '<script src="'.$escape($base.'assets/saas-themes.js?v=20261208-r03.1').'"></script>'."\n";
    echo '<link rel="stylesheet" href="'.$escape($base.'assets/r01-ui-contrast.css?v=20261207.1').'">'."\n";
}

function brand_luminance(string $hex): float {
    $channels = array_map(static function(string $pair): float {
        $value = hexdec($pair)/255;
        return $value <= 0.04045 ? $value/12.92 : (($value+0.055)/1.055)**2.4;
    }, str_split(substr($hex,1),2));
    return 0.2126*$channels[0] + 0.7152*$channels[1] + 0.0722*$channels[2];
}

function brand_contrast_text(string $background, ?string $preferred): string {
    $bg = brand_luminance($background);
    if ($preferred !== null) {
        $fg = brand_luminance($preferred);
        if ((max($fg,$bg)+0.05)/(min($fg,$bg)+0.05) >= 4.5) return $preferred;
    }
    return 1.05/($bg+0.05) >= ($bg+0.05)/0.05 ? '#FFFFFF' : '#000000';
}

function brand_css(array $brand): string {
    $declarations = [];
    foreach (SITE_BRAND_COLORS as $key => $default) {
        $color = $brand['colors'][$key];
        $declarations['--brand-'.$key] = preg_match('/^#[a-f0-9]{6}$/iD',$color) ? $color : $default;
    }
    foreach (['background','surface','primary','secondary','accent'] as $key) {
        $preferred = in_array($key,['surface','background'],true) ? $declarations['--brand-text'] : null;
        $declarations['--brand-on-'.$key] = brand_contrast_text($declarations['--brand-'.$key],$preferred);
    }
    foreach (SITE_BRAND_FONTS as $key => $default) {
        $choice = SITE_BRAND_FONT_CHOICES[$brand['fonts'][$key]] ?? SITE_BRAND_FONT_CHOICES[$default];
        $declarations['--brand-font-'.$key] = $choice[1];
    }
    $directory = str_replace('\\','/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $segments = array_filter(explode('/',$directory), static fn(string $part): bool => $part !== '' && $part !== '.');
    $mount = implode('/',array_map(static fn(string $part): string => rawurlencode(rawurldecode($part)), $segments));
    $root = '/'.($mount === '' ? '' : $mount.'/');
    $declarations['--brand-workspace-photo'] = 'url("'.brand_logo_url('demo',$root).'")';
    $lines = '';
    foreach ($declarations as $property => $value) $lines .= "  $property: $value;\n";
    return ":root {\n".$lines."}\n";
}

