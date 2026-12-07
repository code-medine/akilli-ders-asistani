<?php
/**
 * Akıllı Ders ve Çalışma Asistanı - Kaldırma Temizliği
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

$tablolar = array(
    $wpdb->prefix . 'adca_plan_konulari',
    $wpdb->prefix . 'adca_sinavlar',
    $wpdb->prefix . 'adca_odevler',
    $wpdb->prefix . 'adca_notlar',
    $wpdb->prefix . 'adca_dersler',
);

foreach ($tablolar as $tablo) {
    $wpdb->query("DROP TABLE IF EXISTS {$tablo}");
}

delete_option('adca_db_version');
delete_option('adca_legacy_migrated');
delete_option('adca_dersler');
delete_option('adca_notlar');
delete_option('adca_odevler');
delete_option('adca_sinavlar');
delete_option('adca_calisma_plani');