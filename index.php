<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
// نقطة دخول احتياطية للرئيسية (لخوادم لا تقرأ قواعد .htaccess أو تستخدم DirectoryIndex الافتراضي)
require __DIR__ . '/home.php';
