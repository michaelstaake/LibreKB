<?php
if (!class_exists('Setting') || !class_exists('Favicon')) {
    return;
}

try {
    $faviconSetting = new Setting();
    $faviconTag = Favicon::linkTag(
        $faviconSetting->getValue('favicon_mode'),
        $faviconSetting->getValue('favicon_url'),
        $faviconSetting->getValue('site_logo')
    );
    if ($faviconTag !== '') {
        echo $faviconTag . "\n        ";
    }
} catch (Exception $e) {
}
