<?php
declare(strict_types=1);

function brand_editor_state(): array {
    $brand = brand_config();
    $stock = [];
    foreach (SITE_BRAND_LOGOS as $slot => $path) $stock[$slot] = $path;
    return ['brand'=>$brand, 'logoUrls'=>brand_public_identity()['logos'], 'fields'=>brand_copy_fields(),
        'defaults'=>['name'=>'Revupix','colors'=>SITE_BRAND_COLORS,'fonts'=>SITE_BRAND_FONTS,'logos'=>$stock],
        'fontChoices'=>array_map(static fn(array $choice): string => $choice[0], SITE_BRAND_FONT_CHOICES)];
}

function brand_text_value(mixed $value, string $label, int $maxLength, bool $optional=false): string {
    if (!is_string($value)) fail('Enter text for '.$label.'.');
    $value = trim(str_replace(["\r\n","\r"],"\n",$value));
    if ((!$optional && $value === '') || mb_strlen($value) > $maxLength || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',$value)) {
        fail('Check '.$label.'. It accepts up to '.$maxLength.' characters.');
    }
    return $value;
}

function brand_upload_image(mixed $upload, string $slot): string {
    $photo = in_array($slot,SITE_BRAND_PHOTOS,true);
    $maxBytes = $photo ? 2097152 : 1048576;
    $maxPixels = $photo ? 12582912 : 4194304;
    $limit = $photo ? '2 MiB' : '1 MiB';
    if (!is_string($upload) || strlen($upload) > ceil($maxBytes*4/3)+40 ||
        !preg_match('~^data:image/(png|jpeg|webp);base64,~D',$upload,$type)) {
        fail('Choose a PNG, JPEG or WebP image up to '.$limit.'.');
    }
    $bytes = base64_decode(substr($upload,strlen($type[0])),true);
    if ($bytes === false || strlen($bytes) > $maxBytes) fail('Image exceeds '.$limit.' or is unreadable.');
    $info = @getimagesizefromstring($bytes);
    if (!$info || $info['mime'] !== 'image/'.$type[1] || max($info[0],$info[1]) > 4096 ||
        $info[0] < 1 || $info[1] < 1 || $info[0]*$info[1] > $maxPixels) {
        fail('Choose a readable image up to 4096 pixels per side and '.($photo ? '12' : '4').' megapixels.');
    }
    $source = @imagecreatefromstring($bytes);
    if (!$source) fail('Could not read the image.');
    [$widthLimit,$heightLimit] = $photo ? [1600,1000] : ($slot === 'icon' ? [256,256] : [1280,600]);
    $scale = min(1,$widthLimit/$info[0],$heightLimit/$info[1]);
    $width = max(1,(int)round($info[0]*$scale));
    $height = max(1,(int)round($info[1]*$scale));
    $canvas = imagecreatetruecolor($width,$height);
    imagealphablending($canvas,false);
    imagesavealpha($canvas,true);
    imagefill($canvas,0,0,imagecolorallocatealpha($canvas,0,0,0,127));
    imagecopyresampled($canvas,$source,0,0,0,0,$width,$height,$info[0],$info[1]);
    ob_start();
    try { $ok = $photo ? imagewebp($canvas,null,88) : imagepng($canvas,null,7); $encoded = ob_get_contents(); }
    finally { ob_end_clean(); }
    if (!$ok || !is_string($encoded) || $encoded === '' || strlen($encoded) > $maxBytes) fail('Use a smaller image.');
    return $encoded;
}

function brand_array_fields(array $input, string $key, array $allowed): array {
    $changes = $input[$key] ?? [];
    if (!is_array($changes) || array_diff_key($changes,$allowed)) fail('Invalid '.$key.' field.');
    return $changes;
}

function brand_save(array $input, int $uid): array {
    $revision = $input['revision'] ?? null;
    if (!is_string($revision) || $revision !== brand_config()['revision']) fail('Branding has changed since this editor opened. Reload before publishing.',409);
    $reset = ($input['reset'] ?? false) === true;
    $colors = brand_array_fields($input,'colors',SITE_BRAND_COLORS);
    foreach ($colors as $k => $v) {
        if (!is_string($v) || !preg_match('/^#[a-f0-9]{6}$/iD',$v)) fail('Choose a six-digit hex color for '.$k.'.');
        $colors[$k] = strtoupper($v);
    }
    $fonts = brand_array_fields($input,'fonts',SITE_BRAND_FONTS);
    foreach ($fonts as $font) if (!is_string($font) || !isset(SITE_BRAND_FONT_CHOICES[$font])) fail('Choose a font from the list.');
    $schema = brand_copy_fields();
    $copy = brand_array_fields($input,'copy',$schema);
    foreach ($copy as $k => $v) {
        $field = $schema[$k];
        $copy[$k] = brand_text_value($v,$field['label'],$field['max'] ?? (!empty($field['multiline']) ? 2000 : 300),!empty($field['optional']));
    }
    $uploads = [];
    foreach (brand_array_fields($input,'logos',SITE_BRAND_LOGOS) as $slot => $upload) {
        $uploads[$slot] = $upload === null ? null : brand_upload_image($upload,$slot);
    }
    $name = array_key_exists('name',$input) ? brand_text_value($input['name'],'product name',64) : null;
    db()->beginTransaction();
    try {
        // Materialize the default row once, including concurrent first-time edits.
        sql("INSERT INTO settings(name,value_json) VALUES(?,JSON_OBJECT()) ON DUPLICATE KEY UPDATE name=VALUES(name)",[SITE_BRAND_KEY]);
        $saved = json_decode(sql("SELECT value_json FROM settings WHERE name=? FOR UPDATE",[SITE_BRAND_KEY])->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
        if (($saved['revision'] ?? 'kit-1') !== $revision) fail('Another administrator just published changes. Reload before publishing.',409);
        if ($reset) {
            $saved = [];
            $uploads = array_fill_keys(array_keys(SITE_BRAND_LOGOS),null);
        } else {
            if ($name !== null) $saved['name'] = $name;
            foreach (['colors'=>$colors,'fonts'=>$fonts,'copy'=>$copy] as $group => $updates) {
                $saved[$group] = array_replace($saved[$group] ?? [],$updates);
            }
            // Keep only editorial overrides so a later release can improve untouched defaults.
            foreach ($saved['copy'] as $k => $v) if (!isset($schema[$k]) || $schema[$k]['default'] === $v) unset($saved['copy'][$k]);
        }
        foreach ($uploads as $slot => $encoded) {
            $key = 'site_identity_logo_'.$slot;
            if ($encoded === null) {
                sql('DELETE FROM settings WHERE name=?',[$key]);
                unset($saved['logos'][$slot]);
            } else {
                $saved['logos'][$slot] = hash('sha256',$encoded);
                put_setting($key,base64_encode($encoded));
            }
        }
        $saved['revision'] = bin2hex(random_bytes(12));
        put_setting(SITE_BRAND_KEY,$saved);
        audit($reset ? 'admin.brand_restored' : 'admin.brand_published',['revision'=>$saved['revision']],$uid);
        db()->commit();
    } catch (Throwable $error) {
        if (db()->inTransaction()) db()->rollBack();
        throw $error;
    }
    brand_config(true);
    return brand_editor_state();
}

