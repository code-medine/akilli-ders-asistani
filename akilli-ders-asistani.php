<?php
/**
 * Plugin Name: Akıllı Ders ve Çalışma Asistanı
 * Description: Ders, not, ödev, sınav takibi, akıllı bildirimler, yüzdelik ilerleme ve çalışma planı eklentisi (MySQL tablolu ve ilişkisel yapı).
 * Version: 2.1.3
 * Author: Açelya
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ADCA_DB_VERSION', '2.1.3');

function adca_tables() {
    global $wpdb;
    return array(
        'dersler'  => $wpdb->prefix . 'adca_dersler',
        'notlar'   => $wpdb->prefix . 'adca_notlar',
        'odevler'  => $wpdb->prefix . 'adca_odevler',
        'sinavlar' => $wpdb->prefix . 'adca_sinavlar',
        'planlar'  => $wpdb->prefix . 'adca_plan_konulari',
    );
}

function adca_activate_plugin() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $charset_collate = $wpdb->get_charset_collate();
    $t = adca_tables();

    $sql_dersler = "CREATE TABLE {$t['dersler']} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        ders_adi VARCHAR(190) NOT NULL,
        olusturma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY ders_adi (ders_adi)
    ) $charset_collate;";

    $sql_notlar = "CREATE TABLE {$t['notlar']} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        ders_id BIGINT(20) UNSIGNED NOT NULL,
        icerik LONGTEXT NOT NULL,
        olusturma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY ders_id (ders_id)
    ) $charset_collate;";

    $sql_odevler = "CREATE TABLE {$t['odevler']} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        ders_id BIGINT(20) UNSIGNED NOT NULL,
        baslik VARCHAR(220) NOT NULL,
        teslim_tarihi DATE NOT NULL,
        tamamlandi TINYINT(1) NOT NULL DEFAULT 0,
        olusturma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY ders_id (ders_id),
        KEY teslim_tarihi (teslim_tarihi)
    ) $charset_collate;";

    $sql_sinavlar = "CREATE TABLE {$t['sinavlar']} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        ders_id BIGINT(20) UNSIGNED NOT NULL,
        baslik VARCHAR(220) NOT NULL,
        sinav_tarihi DATE NOT NULL,
        olusturma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY ders_id (ders_id),
        KEY sinav_tarihi (sinav_tarihi)
    ) $charset_collate;";

    $sql_planlar = "CREATE TABLE {$t['planlar']} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        ders_id BIGINT(20) UNSIGNED NOT NULL,
        sinav_tarihi DATE NOT NULL,
        gunluk_saat INT UNSIGNED NOT NULL DEFAULT 1,
        calisma_tarihi DATE NOT NULL,
        konu VARCHAR(255) NOT NULL,
        tamamlandi TINYINT(1) NOT NULL DEFAULT 0,
        sira_no INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        KEY ders_id (ders_id),
        KEY calisma_tarihi (calisma_tarihi)
    ) $charset_collate;";

    dbDelta($sql_dersler);
    dbDelta($sql_notlar);
    dbDelta($sql_odevler);
    dbDelta($sql_sinavlar);
    dbDelta($sql_planlar);

    update_option('adca_db_version', ADCA_DB_VERSION);
    adca_migrate_legacy_options();
}
register_activation_hook(__FILE__, 'adca_activate_plugin');

function adca_check_db() {
    if (get_option('adca_db_version') !== ADCA_DB_VERSION) {
        adca_activate_plugin();
    }
}
add_action('plugins_loaded', 'adca_check_db');

function adca_migrate_legacy_options() {
    if (get_option('adca_legacy_migrated') === '1') {
        return;
    }

    global $wpdb;
    $t = adca_tables();

    $old_dersler  = get_option('adca_dersler', array());
    $old_notlar   = get_option('adca_notlar', array());
    $old_odevler  = get_option('adca_odevler', array());
    $old_sinavlar = get_option('adca_sinavlar', array());
    $old_plan     = get_option('adca_calisma_plani', array());
    $ders_map     = array();

    if (is_array($old_dersler)) {
        foreach ($old_dersler as $ders_adi) {
            $ders_adi = sanitize_text_field((string) $ders_adi);
            if ($ders_adi === '') {
                continue;
            }
            $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['dersler']} WHERE ders_adi = %s", $ders_adi));
            if (!$existing) {
                $wpdb->insert($t['dersler'], array('ders_adi' => $ders_adi), array('%s'));
                $existing = $wpdb->insert_id;
            }
            if ($existing) {
                $ders_map[$ders_adi] = (int) $existing;
            }
        }
    }

    $ensure_ders = function ($ders_adi) use ($wpdb, $t, &$ders_map) {
        $ders_adi = sanitize_text_field((string) $ders_adi);
        if ($ders_adi === '') {
            $ders_adi = 'Genel Ders';
        }
        if (isset($ders_map[$ders_adi])) {
            return $ders_map[$ders_adi];
        }
        $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['dersler']} WHERE ders_adi = %s", $ders_adi));
        if ($existing) {
            $ders_map[$ders_adi] = (int) $existing;
            return (int) $existing;
        }
        $wpdb->insert($t['dersler'], array('ders_adi' => $ders_adi), array('%s'));
        $id = (int) $wpdb->insert_id;
        $ders_map[$ders_adi] = $id;
        return $id;
    };

    if (is_array($old_notlar)) {
        foreach ($old_notlar as $not) {
            if (!is_array($not) || empty($not['icerik'])) {
                continue;
            }
            $did = $ensure_ders($not['ders'] ?? 'Genel Ders');
            $wpdb->insert(
                $t['notlar'],
                array(
                    'ders_id'          => $did,
                    'icerik'           => sanitize_textarea_field((string) $not['icerik']),
                    'olusturma_tarihi' => current_time('mysql'),
                ),
                array('%d', '%s', '%s')
            );
        }
    }

    if (is_array($old_odevler)) {
        foreach ($old_odevler as $odev) {
            if (!is_array($odev) || empty($odev['baslik']) || empty($odev['tarih'])) {
                continue;
            }
            $did = $ensure_ders($odev['ders'] ?? 'Genel Ders');
            $wpdb->insert(
                $t['odevler'],
                array(
                    'ders_id'       => $did,
                    'baslik'        => sanitize_text_field((string) $odev['baslik']),
                    'teslim_tarihi' => sanitize_text_field((string) $odev['tarih']),
                    'tamamlandi'    => !empty($odev['tamamlandi']) ? 1 : 0,
                ),
                array('%d', '%s', '%s', '%d')
            );
        }
    }

    if (is_array($old_sinavlar)) {
        foreach ($old_sinavlar as $sinav) {
            if (!is_array($sinav) || empty($sinav['baslik']) || empty($sinav['tarih'])) {
                continue;
            }
            $did = $ensure_ders($sinav['ders'] ?? 'Genel Ders');
            $wpdb->insert(
                $t['sinavlar'],
                array(
                    'ders_id'      => $did,
                    'baslik'       => sanitize_text_field((string) $sinav['baslik']),
                    'sinav_tarihi' => sanitize_text_field((string) $sinav['tarih']),
                ),
                array('%d', '%s', '%s')
            );
        }
    }

    if (is_array($old_plan) && !empty($old_plan['program']) && is_array($old_plan['program'])) {
        $did     = $ensure_ders($old_plan['ders'] ?? 'Genel Ders');
        $sinav_t = sanitize_text_field((string) ($old_plan['sinav_tarihi'] ?? current_time('Y-m-d')));
        $saat    = max(1, absint($old_plan['gunluk_saat'] ?? 1));
        $sira    = 0;

        foreach ($old_plan['program'] as $tarih => $konular) {
            if (!is_array($konular)) {
                continue;
            }
            foreach ($konular as $konu) {
                if (!is_array($konu) || empty($konu['konu'])) {
                    continue;
                }
                $wpdb->insert(
                    $t['planlar'],
                    array(
                        'ders_id'         => $did,
                        'sinav_tarihi'    => $sinav_t,
                        'gunluk_saat'     => $saat,
                        'calisma_tarihi'  => sanitize_text_field((string) $tarih),
                        'konu'            => sanitize_text_field((string) $konu['konu']),
                        'tamamlandi'      => !empty($konu['tamamlandi']) ? 1 : 0,
                        'sira_no'         => $sira++,
                    ),
                    array('%d', '%s', '%d', '%s', '%s', '%d', '%d')
                );
            }
        }
    }

    update_option('adca_legacy_migrated', '1');
}

function adca_set_notice($message, $type = 'success') {
    $user_id = get_current_user_id();
    set_transient(
        'adca_notice_' . $user_id,
        array(
            'message' => (string) $message,
            'type'    => in_array($type, array('success', 'error', 'warning', 'info'), true) ? $type : 'success',
        ),
        60
    );
}

function adca_render_notice() {
    $user_id = get_current_user_id();
    $key     = 'adca_notice_' . $user_id;
    $notice  = get_transient($key);

    if (!is_array($notice) || empty($notice['message'])) {
        return;
    }

    delete_transient($key);
    $class = 'notice notice-' . esc_attr($notice['type']) . ' is-dismissible';
    echo '<div class="' . $class . '"><p>' . esc_html($notice['message']) . '</p></div>';
}

function adca_redirect($page_slug = 'akilli-ders-asistani') {
    wp_safe_redirect(admin_url('admin.php?page=' . $page_slug));
    exit;
}

function adca_kalan_gun_etiketi($tarih_str) {
    $hedef = DateTimeImmutable::createFromFormat('!Y-m-d', $tarih_str, wp_timezone());
    $bugun = new DateTimeImmutable('today', wp_timezone());
    if (!($hedef instanceof DateTimeImmutable)) {
        return '';
    }
    $diff = (int) $bugun->diff($hedef)->format('%r%a');
    if ($diff === 0) {
        return 'Bugün';
    }
    if ($diff > 0) {
        return $diff . ' gün kaldı';
    }
    return abs($diff) . ' gün geçti';
}

function adca_ogrenci_rozeti($yuzde) {
    if ($yuzde >= 90) {
        return array('rozet' => '👑 Süper Yıldız Öğrenci', 'mesaj' => 'Harika gidiyorsun! Hedeflerinin zirvesindesin.');
    }
    if ($yuzde >= 50) {
        return array('rozet' => '🌟 Çalışkan Kaşif', 'mesaj' => 'Yarısından fazlasını tamamladın, tempoyu koru!');
    }
    if ($yuzde > 0) {
        return array('rozet' => '🌱 Minik Filiz', 'mesaj' => 'İlk adımları attın, her konu seni bir adım ileri taşır!');
    }
    return array('rozet' => '🎨 Hayalperest Başlangıç', 'mesaj' => 'Bugün küçük bir konu veya ödevle yıldız toplamaya başla!');
}

function adca_bildirimleri_topla($odevler, $sinavlar, $plan_satirlari, $plan_yuzde, $odev_yuzde) {
    $bildirimler = array();
    $bugun_dt    = new DateTimeImmutable('today', wp_timezone());

    foreach ($odevler as $odev) {
        if (!empty($odev->tamamlandi) || empty($odev->teslim_tarihi)) {
            continue;
        }
        $teslim_dt = DateTimeImmutable::createFromFormat('!Y-m-d', $odev->teslim_tarihi, wp_timezone());
        if (!($teslim_dt instanceof DateTimeImmutable)) {
            continue;
        }
        $fark = (int) $bugun_dt->diff($teslim_dt)->format('%r%a');
        $ders = $odev->ders_adi ?: 'Genel Ders';

        if ($fark < 0) {
            $bildirimler[] = array(
                'seviye' => 'acil',
                'ikon'   => '🎈',
                'baslik' => 'Gecikmiş Ödev: ' . $odev->baslik,
                'detay'  => $ders . ' · ' . abs($fark) . ' gün geçti, hemen bitirelim!',
            );
        } elseif ($fark === 0) {
            $bildirimler[] = array(
                'seviye' => 'acil',
                'ikon'   => '⏰',
                'baslik' => 'Bugün Teslim: ' . $odev->baslik,
                'detay'  => $ders . ' · Son teslim günü bugün!',
            );
        } elseif ($fark <= 3) {
            $bildirimler[] = array(
                'seviye' => 'uyari',
                'ikon'   => '🌟',
                'baslik' => 'Yaklaşan Ödev: ' . $odev->baslik,
                'detay'  => $ders . ' · ' . $fark . ' gün kaldı',
            );
        }
    }

    foreach ($sinavlar as $sinav) {
        if (empty($sinav->sinav_tarihi)) {
            continue;
        }
        $sinav_dt = DateTimeImmutable::createFromFormat('!Y-m-d', $sinav->sinav_tarihi, wp_timezone());
        if (!($sinav_dt instanceof DateTimeImmutable)) {
            continue;
        }
        $fark = (int) $bugun_dt->diff($sinav_dt)->format('%r%a');
        $ders = $sinav->ders_adi ?: 'Genel Ders';

        if ($fark === 0) {
            $bildirimler[] = array(
                'seviye' => 'acil',
                'ikon'   => '🍀',
                'baslik' => 'Sınav Bugün: ' . $sinav->baslik,
                'detay'  => $ders . ' · Kendine güven, harika geçecek!',
            );
        } elseif ($fark > 0 && $fark <= 7) {
            $bildirimler[] = array(
                'seviye' => 'bilgi',
                'ikon'   => '🦋',
                'baslik' => 'Yaklaşan Sınav: ' . $sinav->baslik,
                'detay'  => $ders . ' · ' . $fark . ' gün sonra',
            );
        }
    }

    if (!empty($plan_satirlari) && $plan_yuzde === 100) {
        $plan_ders = $plan_satirlari[0]->ders_adi ?: 'Planındaki';
        $bildirimler[] = array(
            'seviye' => 'basari',
            'ikon'   => '🏅',
            'baslik' => 'Çalışma Planı %100 Tamamlandı!',
            'detay'  => $plan_ders . ' tüm konular yıldız gibi parlıyor!',
        );
    } elseif (!empty($odevler) && $odev_yuzde === 100) {
        $bildirimler[] = array(
            'seviye' => 'basari',
            'ikon'   => '🌈',
            'baslik' => 'Tüm Ödevler Tamamlandı!',
            'detay'  => 'Bütün ödevlerini tamamladın, süpersin!',
        );
    }

    return $bildirimler;
}

function adca_ders_yuzdesi_hesapla($ders_id, $odevler, $plan_satirlari) {
    $toplam     = 0;
    $tamamlanan = 0;

    foreach ($odevler as $odev) {
        if ((int) ($odev->ders_id ?? 0) === (int) $ders_id) {
            $toplam++;
            if (!empty($odev->tamamlandi)) {
                $tamamlanan++;
            }
        }
    }

    foreach ($plan_satirlari as $satir) {
        if ((int) ($satir->ders_id ?? 0) === (int) $ders_id) {
            $toplam++;
            if (!empty($satir->tamamlandi)) {
                $tamamlanan++;
            }
        }
    }

    if ($toplam === 0) {
        return array('yuzde' => 0, 'tamamlanan' => 0, 'toplam' => 0);
    }

    return array(
        'yuzde'      => (int) round(($tamamlanan / $toplam) * 100),
        'tamamlanan' => $tamamlanan,
        'toplam'     => $toplam,
    );
}

function adca_render_footer() {
    echo '<footer class="adca-footer">';
    echo '<div class="adca-footer-left">★ <strong>Akıllı Ders ve Çalışma Asistanı</strong> &bull; Sürüm ' . esc_html(ADCA_DB_VERSION) . ' &bull; İlişkisel MySQL Tabloları Aktif</div>';
    echo '<div class="adca-footer-right">Ön Yüz Kısa Kodu: <code>[akilli_ders_asistani]</code> &bull; İçerik Yönetim Sistemleri Projesi ✿</div>';
    echo '</footer>';
}

function adca_handle_actions() {
    if (!current_user_can('manage_options') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    global $wpdb;
    $t = adca_tables();

    if (isset($_POST['adca_ders_ekle'])) {
        check_admin_referer('adca_ders_ekle_action');
        $ders_adi = sanitize_text_field(wp_unslash($_POST['ders_adi'] ?? ''));
        if ($ders_adi === '') {
            adca_set_notice('Lütfen geçerli bir ders adı girin.', 'error');
            adca_redirect('akilli-ders-asistani');
        }
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['dersler']} WHERE ders_adi = %s", $ders_adi));
        if ($exists) {
            adca_set_notice('Bu ders zaten kayıtlı.', 'warning');
        } elseif ($wpdb->insert($t['dersler'], array('ders_adi' => $ders_adi), array('%s'))) {
            adca_set_notice('Ders başarıyla eklendi.', 'success');
        } else {
            adca_set_notice('Ders eklenirken veritabanı hatası oluştu.', 'error');
        }
        adca_redirect('akilli-ders-asistani');
    }

    if (isset($_POST['adca_ders_sil'])) {
        check_admin_referer('adca_ders_sil_action');
        $ders_id = absint($_POST['ders_id'] ?? 0);
        if ($ders_id > 0) {
            $wpdb->delete($t['notlar'], array('ders_id' => $ders_id), array('%d'));
            $wpdb->delete($t['odevler'], array('ders_id' => $ders_id), array('%d'));
            $wpdb->delete($t['sinavlar'], array('ders_id' => $ders_id), array('%d'));
            $wpdb->delete($t['planlar'], array('ders_id' => $ders_id), array('%d'));
            if ($wpdb->delete($t['dersler'], array('id' => $ders_id), array('%d')) !== false) {
                adca_set_notice('Ders ve bağlı kayıtları silindi.', 'success');
            } else {
                adca_set_notice('Ders silinemedi.', 'error');
            }
        }
        adca_redirect('akilli-ders-asistani');
    }

    if (isset($_POST['adca_not_ekle'])) {
        check_admin_referer('adca_not_ekle_action');
        $ders_id = absint($_POST['not_ders_id'] ?? 0);
        $icerik  = sanitize_textarea_field(wp_unslash($_POST['not_icerik'] ?? ''));
        if ($ders_id <= 0 || trim($icerik) === '') {
            adca_set_notice('Ders seçimi ve not içeriği zorunludur.', 'error');
            adca_redirect('akilli-ders-asistani');
        }
        if ($wpdb->insert($t['notlar'], array('ders_id' => $ders_id, 'icerik' => $icerik, 'olusturma_tarihi' => current_time('mysql')), array('%d', '%s', '%s'))) {
            adca_set_notice('Ders notu kaydedildi.', 'success');
        } else {
            adca_set_notice('Not kaydedilirken hata oluştu.', 'error');
        }
        adca_redirect('akilli-ders-asistani');
    }

    if (isset($_POST['adca_not_sil'])) {
        check_admin_referer('adca_not_sil_action');
        $not_id = absint($_POST['not_id'] ?? 0);
        if ($not_id > 0 && $wpdb->delete($t['notlar'], array('id' => $not_id), array('%d')) !== false) {
            adca_set_notice('Not silindi.', 'success');
        } else {
            adca_set_notice('Not silinemedi.', 'error');
        }
        adca_redirect('akilli-ders-asistani');
    }

    if (isset($_POST['adca_odev_ekle'])) {
        check_admin_referer('adca_odev_ekle_action');
        $ders_id = absint($_POST['odev_ders_id'] ?? 0);
        $baslik  = sanitize_text_field(wp_unslash($_POST['odev_baslik'] ?? ''));
        $tarih   = sanitize_text_field(wp_unslash($_POST['odev_tarih'] ?? ''));
        $dt      = DateTimeImmutable::createFromFormat('!Y-m-d', $tarih, wp_timezone());
        if ($ders_id <= 0 || $baslik === '' || !($dt instanceof DateTimeImmutable)) {
            adca_set_notice('Lütfen ödev adı, ders ve geçerli bir teslim tarihi girin.', 'error');
            adca_redirect('akilli-ders-asistani');
        }
        if ($wpdb->insert($t['odevler'], array('ders_id' => $ders_id, 'baslik' => $baslik, 'teslim_tarihi' => $dt->format('Y-m-d'), 'tamamlandi' => 0), array('%d', '%s', '%s', '%d'))) {
            adca_set_notice('Ödev eklendi.', 'success');
        } else {
            adca_set_notice('Ödev eklenirken hata oluştu.', 'error');
        }
        adca_redirect('akilli-ders-asistani');
    }

    if (isset($_POST['adca_odev_durum'])) {
        check_admin_referer('adca_odev_durum_action');
        $odev_id    = absint($_POST['odev_id'] ?? 0);
        $yeni_durum = !empty($_POST['tamamlandi']) ? 1 : 0;
        if ($odev_id > 0) {
            $wpdb->update($t['odevler'], array('tamamlandi' => $yeni_durum), array('id' => $odev_id), array('%d'), array('%d'));
            adca_set_notice($yeni_durum ? 'Ödev tamamlandı olarak işaretlendi.' : 'Ödev tekrar bekleyenlere alındı.', 'success');
        }
        adca_redirect('akilli-ders-asistani');
    }

    if (isset($_POST['adca_odev_sil'])) {
        check_admin_referer('adca_odev_sil_action');
        $odev_id = absint($_POST['odev_id'] ?? 0);
        if ($odev_id > 0 && $wpdb->delete($t['odevler'], array('id' => $odev_id), array('%d')) !== false) {
            adca_set_notice('Ödev silindi.', 'success');
        } else {
            adca_set_notice('Ödev silinemedi.', 'error');
        }
        adca_redirect('akilli-ders-asistani');
    }

    if (isset($_POST['adca_sinav_ekle'])) {
        check_admin_referer('adca_sinav_ekle_action');
        $ders_id = absint($_POST['sinav_ders_id'] ?? 0);
        $baslik  = sanitize_text_field(wp_unslash($_POST['sinav_baslik'] ?? ''));
        $tarih   = sanitize_text_field(wp_unslash($_POST['sinav_tarih'] ?? ''));
        $dt      = DateTimeImmutable::createFromFormat('!Y-m-d', $tarih, wp_timezone());
        if ($ders_id <= 0 || $baslik === '' || !($dt instanceof DateTimeImmutable)) {
            adca_set_notice('Lütfen sınav adı, ders ve geçerli bir sınav tarihi girin.', 'error');
            adca_redirect('akilli-ders-asistani');
        }
        if ($wpdb->insert($t['sinavlar'], array('ders_id' => $ders_id, 'baslik' => $baslik, 'sinav_tarihi' => $dt->format('Y-m-d')), array('%d', '%s', '%s'))) {
            adca_set_notice('Sınav eklendi.', 'success');
        } else {
            adca_set_notice('Sınav eklenirken hata oluştu.', 'error');
        }
        adca_redirect('akilli-ders-asistani');
    }

    if (isset($_POST['adca_sinav_sil'])) {
        check_admin_referer('adca_sinav_sil_action');
        $sinav_id = absint($_POST['sinav_id'] ?? 0);
        if ($sinav_id > 0 && $wpdb->delete($t['sinavlar'], array('id' => $sinav_id), array('%d')) !== false) {
            adca_set_notice('Sınav silindi.', 'success');
        } else {
            adca_set_notice('Sınav silinemedi.', 'error');
        }
        adca_redirect('akilli-ders-asistani');
    }

    if (isset($_POST['adca_plan_olustur'])) {
        check_admin_referer('adca_plan_olustur_action');
        $ders_id      = absint($_POST['plan_ders_id'] ?? 0);
        $sinav_tarihi = sanitize_text_field(wp_unslash($_POST['plan_tarih'] ?? ''));
        $gunluk_saat  = absint($_POST['plan_saat'] ?? 0);
        $konu_metni   = sanitize_textarea_field(wp_unslash($_POST['plan_konular'] ?? ''));

        $konular = preg_split('/\r\n|\r|\n/', $konu_metni);
        $konular = is_array($konular) ? array_values(array_filter(array_map('trim', $konular))) : array();

        $bugun      = new DateTimeImmutable('today', wp_timezone());
        $sinav_gunu = DateTimeImmutable::createFromFormat('!Y-m-d', $sinav_tarihi, wp_timezone());

        if ($ders_id <= 0 || !($sinav_gunu instanceof DateTimeImmutable) || $sinav_gunu < $bugun || $gunluk_saat <= 0 || empty($konular)) {
            adca_set_notice('Lütfen ders seçin, bugünden ileri bir sınav tarihi, geçerli günlük saat ve en az bir konu girin.', 'error');
            adca_redirect('adca-calisma-plani');
        }

        $wpdb->query("TRUNCATE TABLE {$t['planlar']}");

        $gun_sayisi  = max(1, (int) $bugun->diff($sinav_gunu)->format('%a') + 1);
        $sinav_str   = $sinav_gunu->format('Y-m-d');
        $toplam_konu = count($konular);

        foreach ($konular as $index => $konu) {
            $gun_index       = min($gun_sayisi - 1, (int) floor(($index * $gun_sayisi) / $toplam_konu));
            $calisma_tarihi = $bugun->modify('+' . $gun_index . ' days')->format('Y-m-d');

            $wpdb->insert(
                $t['planlar'],
                array(
                    'ders_id'        => $ders_id,
                    'sinav_tarihi'   => $sinav_str,
                    'gunluk_saat'    => $gunluk_saat,
                    'calisma_tarihi' => $calisma_tarihi,
                    'konu'           => $konu,
                    'tamamlandi'     => 0,
                    'sira_no'        => $index,
                ),
                array('%d', '%s', '%d', '%s', '%s', '%d', '%d')
            );
        }

        adca_set_notice('Çalışma planı veritabanına kaydedildi.', 'success');
        adca_redirect('adca-calisma-plani');
    }

    if (isset($_POST['adca_konu_durum'])) {
        check_admin_referer('adca_konu_durum_action');
        $plan_id    = absint($_POST['plan_id'] ?? 0);
        $yeni_durum = !empty($_POST['tamamlandi']) ? 1 : 0;
        if ($plan_id > 0) {
            $wpdb->update($t['planlar'], array('tamamlandi' => $yeni_durum), array('id' => $plan_id), array('%d'), array('%d'));
            adca_set_notice($yeni_durum ? 'Konu tamamlandı olarak işaretlendi.' : 'Konu durumu geri alındı.', 'success');
        }
        adca_redirect('adca-calisma-plani');
    }

    if (isset($_POST['adca_plan_sifirla'])) {
        check_admin_referer('adca_plan_sifirla_action');
        $wpdb->query("TRUNCATE TABLE {$t['planlar']}");
        adca_set_notice('Çalışma planı sıfırlandı.', 'success');
        adca_redirect('adca-calisma-plani');
    }
}
add_action('admin_init', 'adca_handle_actions');

function adca_admin_menu() {
    add_menu_page(
        'Akıllı Ders ve Çalışma Asistanı',
        'Ders Asistanı',
        'manage_options',
        'akilli-ders-asistani',
        'adca_ana_sayfa',
        'dashicons-welcome-learn-more',
        25
    );

    add_submenu_page(
        'akilli-ders-asistani',
        'Akıllı Çalışma Planı',
        'Çalışma Planım',
        'manage_options',
        'adca-calisma-plani',
        'adca_calisma_plani_sayfasi'
    );
}
add_action('admin_menu', 'adca_admin_menu');

function adca_ders_select_html($name, $dersler) {
    echo '<select name="' . esc_attr($name) . '" required>';
    echo '<option value="">Ders seçiniz</option>';
    foreach ($dersler as $ders) {
        echo '<option value="' . esc_attr($ders->id) . '">' . esc_html($ders->ders_adi) . '</option>';
    }
    echo '</select>';
}

function adca_ana_sayfa() {
    if (!current_user_can('manage_options')) {
        return;
    }

    global $wpdb;
    $t = adca_tables();

    $dersler        = (array) $wpdb->get_results("SELECT id, ders_adi FROM {$t['dersler']} ORDER BY ders_adi ASC");
    $notlar         = (array) $wpdb->get_results("SELECT n.id, n.icerik, n.olusturma_tarihi, d.ders_adi FROM {$t['notlar']} n LEFT JOIN {$t['dersler']} d ON n.ders_id = d.id ORDER BY n.id DESC");
    $odevler        = (array) $wpdb->get_results("SELECT o.id, o.ders_id, o.baslik, o.teslim_tarihi, o.tamamlandi, d.ders_adi FROM {$t['odevler']} o LEFT JOIN {$t['dersler']} d ON o.ders_id = d.id ORDER BY o.teslim_tarihi ASC, o.id DESC");
    $sinavlar       = (array) $wpdb->get_results("SELECT s.id, s.baslik, s.sinav_tarihi, d.ders_adi FROM {$t['sinavlar']} s LEFT JOIN {$t['dersler']} d ON s.ders_id = d.id ORDER BY s.sinav_tarihi ASC, s.id DESC");
    $plan_satirlari = (array) $wpdb->get_results("SELECT p.id, p.ders_id, p.konu, p.tamamlandi, d.ders_adi FROM {$t['planlar']} p LEFT JOIN {$t['dersler']} d ON p.ders_id = d.id ORDER BY p.calisma_tarihi ASC, p.sira_no ASC, p.id ASC");

    $bugun       = current_time('Y-m-d');
    $yaklasanlar = array();

    foreach ($odevler as $odev) {
        if (empty($odev->tamamlandi) && !empty($odev->teslim_tarihi) && $odev->teslim_tarihi >= $bugun) {
            $yaklasanlar[] = array('tur' => 'Ödev', 'baslik' => $odev->baslik, 'ders' => $odev->ders_adi ?: 'Genel Ders', 'tarih' => $odev->teslim_tarihi);
        }
    }

    foreach ($sinavlar as $sinav) {
        if (!empty($sinav->sinav_tarihi) && $sinav->sinav_tarihi >= $bugun) {
            $yaklasanlar[] = array('tur' => 'Sınav', 'baslik' => $sinav->baslik, 'ders' => $sinav->ders_adi ?: 'Genel Ders', 'tarih' => $sinav->sinav_tarihi);
        }
    }

    usort($yaklasanlar, function ($a, $b) {
        return strcmp($a['tarih'], $b['tarih']);
    });

    $plan_toplam = count($plan_satirlari);
    $plan_tamamlanan = 0;
    foreach ($plan_satirlari as $satir) {
        if (!empty($satir->tamamlandi)) {
            $plan_tamamlanan++;
        }
    }
    $plan_yuzde = $plan_toplam > 0 ? (int) round(($plan_tamamlanan / $plan_toplam) * 100) : 0;

    $odev_toplam = count($odevler);
    $odev_tamamlanan = 0;
    foreach ($odevler as $odev) {
        if (!empty($odev->tamamlandi)) {
            $odev_tamamlanan++;
        }
    }
    $odev_yuzde = $odev_toplam > 0 ? (int) round(($odev_tamamlanan / $odev_toplam) * 100) : 0;

    $genel_toplam     = $plan_toplam + $odev_toplam;
    $genel_tamamlanan = $plan_tamamlanan + $odev_tamamlanan;
    $genel_yuzde      = $genel_toplam > 0 ? (int) round(($genel_tamamlanan / $genel_toplam) * 100) : $plan_yuzde;

    $rozet_bilgi = adca_ogrenci_rozeti($genel_yuzde);
    $bildirimler = adca_bildirimleri_topla($odevler, $sinavlar, $plan_satirlari, $plan_yuzde, $odev_yuzde);

    echo '<div class="wrap adca-wrap">';
    adca_render_notice();

    echo '<div class="adca-hero">';
    echo '<span class="adca-eyebrow">★ ÖĞRENCİ MERKEZİ &bull; İLİŞKİSEL MYSQL YAPI &bull; ✿ 🎨</span>';
    echo '<h1>Akıllı Ders ve Çalışma Asistanı <span>👋</span></h1>';
    echo '<p class="adca-subtitle">Derslerini, notlarını, ödevlerini, sınavlarını, akıllı bildirimlerini ve yüzdelik başarılarını renkli panelden yönet!</p>';
    echo '</div>';

    // SÜSLÜ MASKOT & ROZET ŞERİDİ
    echo '<div class="adca-fun-banner">';
    echo '<div class="adca-fun-left"><span class="adca-mascot">🦊</span><span class="adca-rozet-chip">' . esc_html($rozet_bilgi['rozet']) . '</span><small>' . esc_html($rozet_bilgi['mesaj']) . '</small></div>';
    echo '<div class="adca-fun-stars">★ ✿ ✎ 🎈 ★</div>';
    echo '</div>';

    // BİLDİRİMLER
    echo '<section class="adca-section adca-notif-section">';
    echo '<div class="adca-section-head"><div><h2>🔔 Bildirimlerim</h2><p>Yaklaşan veya geciken ödevler, sınavlar ve başarı durumların</p></div><span class="adca-count-pill">★ ' . count($bildirimler) . ' Bildirim</span></div>';
    if (!empty($bildirimler)) {
        echo '<div class="adca-notif-grid">';
        foreach ($bildirimler as $b) {
            echo '<div class="adca-notif-card ' . esc_attr($b['seviye']) . '">';
            echo '<span class="adca-notif-icon">' . esc_html($b['ikon']) . '</span>';
            echo '<div><strong>' . esc_html($b['baslik']) . '</strong><small>' . esc_html($b['detay']) . '</small></div>';
            echo '</div>';
        }
        echo '</div>';
    } else {
        echo '<p class="adca-empty">🌷 Şu an acil bir gecikme veya kritik teslim bildirimi yok. Her şey harika!</p>';
    }
    echo '</section>';

    // YÜZDELİK DİLİM KARTLARI
    echo '<div class="adca-percent-grid">';
    echo '<div class="adca-percent-card">';
    echo '<div class="adca-percent-top"><span>✦ Çalışma Planı Yüzdesi</span><strong>%' . esc_html($plan_yuzde) . '</strong></div>';
    echo '<div class="adca-progress-track"><div class="adca-progress-fill adca-fill-purple" style="width:' . esc_attr($plan_yuzde) . '%;"></div></div>';
    echo '<small>' . esc_html($plan_tamamlanan) . ' / ' . esc_html($plan_toplam) . ' konu tamamlandı</small>';
    echo '</div>';

    echo '<div class="adca-percent-card">';
    echo '<div class="adca-percent-top"><span>✿ Ödev Tamamlama Yüzdesi</span><strong>%' . esc_html($odev_yuzde) . '</strong></div>';
    echo '<div class="adca-progress-track"><div class="adca-progress-fill adca-fill-mint" style="width:' . esc_attr($odev_yuzde) . '%;"></div></div>';
    echo '<small>' . esc_html($odev_tamamlanan) . ' / ' . esc_html($odev_toplam) . ' ödev tamamlandı</small>';
    echo '</div>';
    echo '</div>';

    echo '<div class="adca-stats-grid">';
    echo '<div class="adca-stat-card stat-purple"><span class="adca-corner-star">★</span><span class="adca-stat-label">Dersler</span><strong>' . count($dersler) . '</strong><small>Kayıtlı ders sayısı</small></div>';
    echo '<div class="adca-stat-card stat-pink"><span class="adca-corner-star">✿</span><span class="adca-stat-label">Notlar</span><strong>' . count($notlar) . '</strong><small>Kaydedilen not sayısı</small></div>';
    echo '<div class="adca-stat-card stat-yellow"><span class="adca-corner-star">✦</span><span class="adca-stat-label">Ödevler</span><strong>' . count($odevler) . '</strong><small>%' . esc_html($odev_yuzde) . ' tamamlandı</small></div>';
    echo '<div class="adca-stat-card stat-green"><span class="adca-corner-star">🍀</span><span class="adca-stat-label">Sınavlar</span><strong>' . count($sinavlar) . '</strong><small>Planlanan sınav sayısı</small></div>';
    echo '</div>';

    // Yaklaşanlar
    echo '<section class="adca-section">';
    echo '<div class="adca-section-head"><div><h2>Yaklaşan Ödevler ve Sınavlar ✿</h2><p>Önümüzdeki tarihli aktif ödev ve sınav takvimi</p></div><span class="adca-count-pill">' . count($yaklasanlar) . ' Kayıt</span></div>';
    if (!empty($yaklasanlar)) {
        echo '<div class="adca-upcoming-grid">';
        foreach (array_slice($yaklasanlar, 0, 6) as $is) {
            $rozet = ($is['tur'] === 'Ödev') ? 'adca-badge-odev' : 'adca-badge-sinav';
            $kalan = adca_kalan_gun_etiketi($is['tarih']);
            echo '<div class="adca-item-card"><div class="adca-item-header"><strong>' . esc_html($is['baslik']) . '</strong><span class="adca-badge ' . esc_attr($rozet) . '">' . esc_html($is['tur']) . '</span></div>';
            echo '<p class="adca-card-sub">Ders: <strong>' . esc_html($is['ders']) . '</strong></p>';
            echo '<div class="adca-card-footer"><span class="adca-meta">Tarih: ' . esc_html($is['tarih']) . '</span>';
            if ($kalan !== '') {
                echo '<span class="adca-pill-soft">' . esc_html($kalan) . '</span>';
            }
            echo '</div></div>';
        }
        echo '</div>';
    } else {
        echo '<p class="adca-empty">Yaklaşan ödev veya sınav bulunmuyor.</p>';
    }
    echo '</section>';

    // Ders yönetimi + Ders Bazlı Yüzdelik Dilimler
    echo '<section class="adca-section">';
    echo '<div class="adca-section-head"><div><h2>Ders Yönetimi ve Yüzdelik İlerleme ★</h2><p>Ders ekleyebilir, ders bazlı yüzdelik dilimleri görebilir veya bağlı kayıtlarıyla kaldırabilirsiniz</p></div><span class="adca-count-pill">' . count($dersler) . ' Ders</span></div>';
    echo '<div class="adca-split-grid"><div class="adca-panel-box"><h3>Yeni Ders Ekle <span class="adca-mini-tag">★ Yeni</span></h3><form method="post" class="adca-form-clean">';
    wp_nonce_field('adca_ders_ekle_action');
    echo '<p><label>Ders Adı</label><br><input type="text" name="ders_adi" placeholder="Örn: Veri Tabanı Yönetim Sistemleri" required></p>';
    echo '<button type="submit" name="adca_ders_ekle" class="button button-primary">Ders Ekle</button></form></div><div class="adca-panel-box"><h3>Kayıtlı Dersler</h3>';
    if (!empty($dersler)) {
        $course_tints   = array('tint-lavender', 'tint-butter', 'tint-rose', 'tint-mint');
        $course_stickers = array('🚀', '🎨', '🦄', '🍀');
        echo '<div class="adca-course-cards">';
        foreach ($dersler as $idx => $ders) {
            $pct_info = adca_ders_yuzdesi_hesapla($ders->id, $odevler, $plan_satirlari);
            $tint     = $course_tints[$idx % count($course_tints)];
            $sticker  = $course_stickers[$idx % count($course_stickers)];
            echo '<div class="adca-course-tile ' . esc_attr($tint) . '">';
            echo '<div class="adca-course-tile-top"><span class="adca-list-title">' . esc_html($sticker) . ' ' . esc_html($ders->ders_adi) . '</span><span class="adca-pct-pill">%' . esc_html($pct_info['yuzde']) . '</span></div>';
            echo '<small class="adca-tile-sub">Tamamlanan: ' . esc_html($pct_info['tamamlanan']) . '/' . esc_html($pct_info['toplam']) . ' adım</small>';
            echo '<div class="adca-progress-track adca-track-sm"><div class="adca-progress-fill adca-fill-purple" style="width:' . esc_attr($pct_info['yuzde']) . '%;"></div></div>';
            echo '<div class="adca-tile-bottom"><form method="post" class="adca-inline-form">';
            wp_nonce_field('adca_ders_sil_action');
            echo '<input type="hidden" name="ders_id" value="' . esc_attr($ders->id) . '"><button type="submit" name="adca_ders_sil" class="button button-secondary">Sil</button></form></div>';
            echo '</div>';
        }
        echo '</div>';
    } else {
        echo '<p class="adca-empty">Henüz ders eklenmedi.</p>';
    }
    echo '</div></div></section>';

    // Notlar
    echo '<section class="adca-section">';
    echo '<div class="adca-section-head"><div><h2>Ders Notları ✎</h2><p>Derse özel konu özetleri ve çalışma notlarını kaydedin</p></div><span class="adca-count-pill">' . count($notlar) . ' Not</span></div>';
    echo '<div class="adca-split-grid"><div class="adca-panel-box"><h3>Yeni Not Kaydet <span class="adca-mini-tag">✿ Defter</span></h3><form method="post" class="adca-form-clean">';
    wp_nonce_field('adca_not_ekle_action');
    echo '<p><label>Ders Seçimi</label><br>';
    adca_ders_select_html('not_ders_id', $dersler);
    echo '</p><p><label>Not İçeriği</label><br><textarea name="not_icerik" rows="4" placeholder="Ders özetini veya önemli noktaları yazınız..." required></textarea></p>';
    echo '<button type="submit" name="adca_not_ekle" class="button button-primary">Not Kaydet</button></form></div><div class="adca-panel-box"><h3>Kaydedilen Notlar</h3>';
    if (!empty($notlar)) {
        foreach ($notlar as $not) {
            echo '<div class="adca-item-card adca-card-note"><div class="adca-item-header"><span class="adca-badge adca-badge-note">★ ' . esc_html($not->ders_adi ?: 'Genel Ders') . '</span>';
            if (!empty($not->olusturma_tarihi)) {
                echo '<span class="adca-meta">' . esc_html($not->olusturma_tarihi) . '</span>';
            }
            echo '</div><p class="adca-note-body">' . nl2br(esc_html($not->icerik)) . '</p><form method="post" class="adca-inline-form">';
            wp_nonce_field('adca_not_sil_action');
            echo '<input type="hidden" name="not_id" value="' . esc_attr($not->id) . '"><button type="submit" name="adca_not_sil" class="button button-secondary">Sil</button></form></div>';
        }
    } else {
        echo '<p class="adca-empty">Henüz not eklenmedi.</p>';
    }
    echo '</div></div></section>';

    // Ödevler
    echo '<section class="adca-section">';
    echo '<div class="adca-section-head"><div><h2>Ödev Takibi ⚡</h2><p>Teslim tarihlerini izleyin ve tamamlanan ödevleri işaretleyin</p></div><span class="adca-count-pill">' . count($odevler) . ' Ödev</span></div>';
    echo '<div class="adca-split-grid"><div class="adca-panel-box"><h3>Yeni Ödev Ekle <span class="adca-mini-tag">⚡ Görev</span></h3><form method="post" class="adca-form-clean">';
    wp_nonce_field('adca_odev_ekle_action');
    echo '<p><label>Ödev Başlığı</label><br><input type="text" name="odev_baslik" placeholder="Örn: Normalizasyon Uygulama Ödevi" required></p>';
    echo '<p><label>Ders Seçimi</label><br>';
    adca_ders_select_html('odev_ders_id', $dersler);
    echo '</p><p><label>Son Teslim Tarihi</label><br><input type="date" name="odev_tarih" required></p>';
    echo '<button type="submit" name="adca_odev_ekle" class="button button-primary">Ödev Ekle</button></form></div><div class="adca-panel-box"><h3>Tanımlı Ödevler</h3>';
    if (!empty($odevler)) {
        foreach ($odevler as $odev) {
            $kalan = adca_kalan_gun_etiketi($odev->teslim_tarihi);
            echo '<div class="adca-item-card adca-card-odev"><div class="adca-item-header"><strong>' . esc_html($odev->baslik) . '</strong>';
            echo '<span class="adca-badge ' . (!empty($odev->tamamlandi) ? 'adca-badge-done' : 'adca-badge-odev') . '">' . (!empty($odev->tamamlandi) ? '★ Tamamlandı' : '✿ Bekliyor') . '</span></div>';
            echo '<p class="adca-card-sub">Ders: <strong>' . esc_html($odev->ders_adi ?: 'Genel Ders') . '</strong></p>';
            echo '<div class="adca-card-footer"><span class="adca-meta">Son Teslim: ' . esc_html($odev->teslim_tarihi) . '</span>';
            if ($kalan !== '' && empty($odev->tamamlandi)) {
                echo '<span class="adca-pill-soft">' . esc_html($kalan) . '</span>';
            }
            echo '</div><div class="adca-card-actions"><form method="post" class="adca-inline-form">';
            wp_nonce_field('adca_odev_durum_action');
            echo '<input type="hidden" name="odev_id" value="' . esc_attr($odev->id) . '">';
            if (empty($odev->tamamlandi)) {
                echo '<input type="hidden" name="tamamlandi" value="1"><button type="submit" name="adca_odev_durum" class="button button-primary">Tamamlandı</button>';
            } else {
                echo '<input type="hidden" name="tamamlandi" value="0"><button type="submit" name="adca_odev_durum" class="button">Geri Al</button>';
            }
            echo '</form> <form method="post" class="adca-inline-form">';
            wp_nonce_field('adca_odev_sil_action');
            echo '<input type="hidden" name="odev_id" value="' . esc_attr($odev->id) . '"><button type="submit" name="adca_odev_sil" class="button button-secondary">Sil</button></form></div></div>';
        }
    } else {
        echo '<p class="adca-empty">Henüz ödev eklenmedi.</p>';
    }
    echo '</div></div></section>';

    // Sınavlar
    echo '<section class="adca-section">';
    echo '<div class="adca-section-head"><div><h2>Sınav Takibi 🍀</h2><p>Vize, final ve quiz tarihlerinizi tek yerden planlayın</p></div><span class="adca-count-pill">' . count($sinavlar) . ' Sınav</span></div>';
    echo '<div class="adca-split-grid"><div class="adca-panel-box"><h3>Yeni Sınav Ekle <span class="adca-mini-tag">🍀 Hedef</span></h3><form method="post" class="adca-form-clean">';
    wp_nonce_field('adca_sinav_ekle_action');
    echo '<p><label>Sınav Adı</label><br><input type="text" name="sinav_baslik" placeholder="Örn: Vize Sınavı" required></p>';
    echo '<p><label>Ders Seçimi</label><br>';
    adca_ders_select_html('sinav_ders_id', $dersler);
    echo '</p><p><label>Sınav Tarihi</label><br><input type="date" name="sinav_tarih" required></p>';
    echo '<button type="submit" name="adca_sinav_ekle" class="button button-primary">Sınav Ekle</button></form></div><div class="adca-panel-box"><h3>Planlanan Sınavlar</h3>';
    if (!empty($sinavlar)) {
        foreach ($sinavlar as $sinav) {
            $kalan = adca_kalan_gun_etiketi($sinav->sinav_tarihi);
            echo '<div class="adca-item-card adca-card-sinav"><div class="adca-item-header"><strong>' . esc_html($sinav->baslik) . '</strong><span class="adca-badge adca-badge-sinav">Sınav</span></div>';
            echo '<p class="adca-card-sub">Ders: <strong>' . esc_html($sinav->ders_adi ?: 'Genel Ders') . '</strong></p>';
            echo '<div class="adca-card-footer"><span class="adca-meta">Sınav Tarihi: ' . esc_html($sinav->sinav_tarihi) . '</span>';
            if ($kalan !== '') {
                echo '<span class="adca-pill-soft">' . esc_html($kalan) . '</span>';
            }
            echo '</div><div class="adca-card-actions"><form method="post" class="adca-inline-form">';
            wp_nonce_field('adca_sinav_sil_action');
            echo '<input type="hidden" name="sinav_id" value="' . esc_attr($sinav->id) . '"><button type="submit" name="adca_sinav_sil" class="button button-secondary">Sil</button></form></div></div>';
        }
    } else {
        echo '<p class="adca-empty">Henüz sınav eklenmedi.</p>';
    }
    echo '</div></div></section>';

    adca_render_footer();
    echo '</div>';
}

function adca_calisma_plani_sayfasi() {
    if (!current_user_can('manage_options')) {
        return;
    }

    global $wpdb;
    $t = adca_tables();

    $dersler        = (array) $wpdb->get_results("SELECT id, ders_adi FROM {$t['dersler']} ORDER BY ders_adi ASC");
    $odevler        = (array) $wpdb->get_results("SELECT id, ders_id, baslik, teslim_tarihi, tamamlandi FROM {$t['odevler']}");
    $sinavlar       = (array) $wpdb->get_results("SELECT s.id, s.baslik, s.sinav_tarihi, d.ders_adi FROM {$t['sinavlar']} s LEFT JOIN {$t['dersler']} d ON s.ders_id = d.id");
    $plan_satirlari = (array) $wpdb->get_results("SELECT p.*, d.ders_adi FROM {$t['planlar']} p LEFT JOIN {$t['dersler']} d ON p.ders_id = d.id ORDER BY p.calisma_tarihi ASC, p.sira_no ASC, p.id ASC");

    $toplam_konu = count($plan_satirlari);
    $tamamlanan_konu = 0;
    foreach ($plan_satirlari as $s) {
        if (!empty($s->tamamlandi)) {
            $tamamlanan_konu++;
        }
    }
    $plan_yuzde = $toplam_konu > 0 ? (int) round(($tamamlanan_konu / $toplam_konu) * 100) : 0;

    $odev_toplam = count($odevler);
    $odev_tamamlanan = 0;
    foreach ($odevler as $o) {
        if (!empty($o->tamamlandi)) {
            $odev_tamamlanan++;
        }
    }
    $odev_yuzde = $odev_toplam > 0 ? (int) round(($odev_tamamlanan / $odev_toplam) * 100) : 0;

    $rozet_bilgi = adca_ogrenci_rozeti($plan_yuzde);
    $bildirimler = adca_bildirimleri_topla($odevler, $sinavlar, $plan_satirlari, $plan_yuzde, $odev_yuzde);

    echo '<div class="wrap adca-wrap">';
    adca_render_notice();

    echo '<div class="adca-hero">';
    echo '<span class="adca-eyebrow">★ YILDIZLI ÇALIŞMA DEFTERİ &bull; İLİŞKİSEL MYSQL YAPI &bull; ✿</span>';
    echo '<h1>Akıllı Çalışma Planı <span>🚀</span></h1>';
    echo '<p class="adca-subtitle">Sınav tarihine ve günlük çalışma sürenize göre konuları günlere paylaştırın, yüzdelik ilerlemenizi ve yıldızlarınızı takip edin.</p>';
    echo '</div>';

    echo '<div class="adca-fun-banner">';
    echo '<div class="adca-fun-left"><span class="adca-mascot">🦊</span><span class="adca-rozet-chip">' . esc_html($rozet_bilgi['rozet']) . '</span><small>' . esc_html($rozet_bilgi['mesaj']) . '</small></div>';
    echo '<div class="adca-fun-stars">★ ✿ ✎ 🎈 ★</div>';
    echo '</div>';

    if (!empty($bildirimler)) {
        echo '<div class="adca-notif-grid" style="margin-bottom:18px;">';
        foreach ($bildirimler as $b) {
            echo '<div class="adca-notif-card ' . esc_attr($b['seviye']) . '">';
            echo '<span class="adca-notif-icon">' . esc_html($b['ikon']) . '</span>';
            echo '<div><strong>' . esc_html($b['baslik']) . '</strong><small>' . esc_html($b['detay']) . '</small></div>';
            echo '</div>';
        }
        echo '</div>';
    }

    echo '<section class="adca-section"><div class="adca-section-head"><div><h2>Çalışma Programı Oluşturucu ✨</h2><p>Konuları satır satır girin, sınava kadar otomatik dağılım oluşturulsun</p></div></div>';
    echo '<div class="adca-split-grid"><div class="adca-panel-box"><h3>Yeni Plan Tanımla <span class="adca-mini-tag">🎨 Renkli</span></h3><form method="post" class="adca-form-clean">';
    wp_nonce_field('adca_plan_olustur_action');
    echo '<p><label>Ders Seçimi</label><br>';
    adca_ders_select_html('plan_ders_id', $dersler);
    echo '</p><p><label>Sınav Tarihi</label><br><input type="date" name="plan_tarih" required></p>';
    echo '<p><label>Günlük Çalışma Süresi (Saat)</label><br><input type="number" name="plan_saat" min="1" max="12" required></p>';
    echo '<p><label>Çalışılacak Konular (Her Satıra Bir Konu)</label><br><textarea name="plan_konular" rows="6" required placeholder="Örneğin:&#10;Veri tabanı temel kavramları&#10;SQL sorguları&#10;JOIN işlemleri&#10;Saklı yordam ve tetikleyiciler"></textarea></p>';
    echo '<button type="submit" name="adca_plan_olustur" class="button button-primary">★ Çalışma Planı Oluştur</button></form></div><div class="adca-panel-box"><h3>Oluşturulan Çalışma Programı</h3>';

    if (!empty($plan_satirlari)) {
        $ilk            = $plan_satirlari[0];
        $program_gruplu = array();
        $toplam         = 0;
        $tamamlanan     = 0;

        foreach ($plan_satirlari as $satir) {
            $program_gruplu[$satir->calisma_tarihi][] = $satir;
            $toplam++;
            if (!empty($satir->tamamlandi)) {
                $tamamlanan++;
            }
        }

        $gunluk_saat = max(1, (int) $ilk->gunluk_saat);
        $toplam_saat = $toplam * $gunluk_saat;
        $yuzde       = ($toplam > 0) ? (int) round(($tamamlanan / $toplam) * 100) : 0;

        echo '<div class="adca-item-card adca-summary-plan"><div class="adca-item-header"><strong>★ ' . esc_html($ilk->ders_adi ?: 'Genel Ders') . '</strong><form method="post" class="adca-inline-form">';
        wp_nonce_field('adca_plan_sifirla_action');
        echo '<button type="submit" name="adca_plan_sifirla" class="button button-secondary">Planı Sıfırla</button></form></div>';
        echo '<p class="adca-card-sub">Sınav: <strong>' . esc_html($ilk->sinav_tarihi) . '</strong> &bull; Günlük: <strong>' . esc_html($gunluk_saat) . ' saat</strong> &bull; Toplam: <strong>' . esc_html($toplam_saat) . ' saat</strong></p>';
        echo '<div class="adca-progress-header"><span>' . esc_html($tamamlanan) . ' / ' . esc_html($toplam) . ' konu tamamlandı</span><strong class="adca-progress-pct">%' . esc_html($yuzde) . '</strong></div>';
        echo '<div class="adca-progress-track"><div class="adca-progress-fill adca-fill-purple" style="width:' . esc_attr($yuzde) . '%;"></div></div></div>';

        $day_tints = array('tint-lavender', 'tint-butter', 'tint-rose', 'tint-mint');
        $d_idx     = 0;

        foreach ($program_gruplu as $tarih => $konular) {
            $gun_toplam = count($konular);
            $gun_bitti  = 0;
            foreach ($konular as $k_item) {
                if (!empty($k_item->tamamlandi)) {
                    $gun_bitti++;
                }
            }
            $gun_pct = $gun_toplam > 0 ? (int) round(($gun_bitti / $gun_toplam) * 100) : 0;
            $tint    = $day_tints[$d_idx % count($day_tints)];
            $d_idx++;

            echo '<div class="adca-item-card ' . esc_attr($tint) . '"><div class="adca-item-header"><strong>✿ ' . esc_html($tarih) . '</strong><span class="adca-pill-soft">%' . esc_html($gun_pct) . ' &bull; ' . esc_html($gunluk_saat) . ' saat/gün</span></div>';
            foreach ($konular as $konu) {
                echo '<div class="adca-topic-row">';
                if (!empty($konu->tamamlandi)) {
                    echo '<span class="adca-done-text"><strong>★ Tamamlandı:</strong> ' . esc_html($konu->konu) . '</span>';
                    echo '<form method="post" class="adca-inline-form">';
                    wp_nonce_field('adca_konu_durum_action');
                    echo '<input type="hidden" name="plan_id" value="' . esc_attr($konu->id) . '"><input type="hidden" name="tamamlandi" value="0"><button type="submit" name="adca_konu_durum" class="button">Geri Al</button></form>';
                } else {
                    echo '<span>✿ ' . esc_html($konu->konu) . '</span>';
                    echo '<form method="post" class="adca-inline-form">';
                    wp_nonce_field('adca_konu_durum_action');
                    echo '<input type="hidden" name="plan_id" value="' . esc_attr($konu->id) . '"><input type="hidden" name="tamamlandi" value="1"><button type="submit" name="adca_konu_durum" class="button button-primary">Tamamlandı</button></form>';
                }
                echo '</div>';
            }
            echo '</div>';
        }
    } else {
        echo '<p class="adca-empty">Henüz çalışma planı oluşturulmadı.</p>';
    }

    echo '</div></div></section>';

    adca_render_footer();
    echo '</div>';
}

function adca_frontend_shortcode() {
    global $wpdb;
    $t = adca_tables();

    $dersler  = (array) $wpdb->get_results("SELECT ders_adi FROM {$t['dersler']} ORDER BY ders_adi ASC");
    $odevler  = (array) $wpdb->get_results("SELECT o.baslik, o.teslim_tarihi, o.tamamlandi, d.ders_adi FROM {$t['odevler']} o LEFT JOIN {$t['dersler']} d ON o.ders_id = d.id ORDER BY o.teslim_tarihi ASC");
    $sinavlar = (array) $wpdb->get_results("SELECT s.baslik, s.sinav_tarihi, d.ders_adi FROM {$t['sinavlar']} s LEFT JOIN {$t['dersler']} d ON s.ders_id = d.id ORDER BY s.sinav_tarihi ASC");

    ob_start();
    echo '<div class="adca-frontend-box"><h3>★ Akıllı Ders ve Çalışma Asistanı — Özet</h3><p><strong>Kayıtlı Ders Sayısı:</strong> ' . count($dersler) . '</p><h4>Yaklaşan Ödevler</h4>';
    if (!empty($odevler)) {
        echo '<ul>';
        foreach ($odevler as $odev) {
            $durum = !empty($odev->tamamlandi) ? 'Tamamlandı' : 'Bekliyor';
            echo '<li>' . esc_html($odev->baslik) . ' (' . esc_html($odev->ders_adi ?: 'Genel Ders') . ') — ' . esc_html($odev->teslim_tarihi) . ' [' . esc_html($durum) . ']</li>';
        }
        echo '</ul>';
    } else {
        echo '<p>Henüz ödev kaydı yok.</p>';
    }
    echo '<h4>Planlanan Sınavlar</h4>';
    if (!empty($sinavlar)) {
        echo '<ul>';
        foreach ($sinavlar as $sinav) {
            echo '<li>' . esc_html($sinav->baslik) . ' (' . esc_html($sinav->ders_adi ?: 'Genel Ders') . ') — ' . esc_html($sinav->sinav_tarihi) . '</li>';
        }
        echo '</ul>';
    } else {
        echo '<p>Henüz sınav kaydı yok.</p>';
    }
    echo '</div>';
    return ob_get_clean();
}
add_shortcode('akilli_ders_asistani', 'adca_frontend_shortcode');

function adca_admin_styles() {
    $sayfa = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if (!in_array($sayfa, array('akilli-ders-asistani', 'adca-calisma-plani'), true)) {
        return;
    }

    echo '<style>
        .adca-wrap { max-width: 1220px; margin-top: 18px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #26213a; }
        .adca-hero { background: linear-gradient(125deg, #6d28d9 0%, #db2777 55%, #f97316 100%); color: #ffffff; padding: 26px 28px; border-radius: 20px; margin-bottom: 16px; box-shadow: 0 10px 26px rgba(109, 40, 217, 0.18); }
        .adca-eyebrow { display: inline-block; font-size: 11px; letter-spacing: 0.08em; font-weight: 800; color: #fef08a; background: rgba(255,255,255,0.16); padding: 4px 11px; border-radius: 999px; margin-bottom: 8px; }
        .adca-hero h1 { color: #ffffff; font-size: 25px; font-weight: 900; margin: 0 0 8px; padding: 0; line-height: 1.3; }
        .adca-subtitle { color: rgba(255,255,255,0.92); font-size: 14px; margin: 0; line-height: 1.5; }

        .adca-fun-banner { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; background: linear-gradient(120deg, #f3ebff 0%, #fff0f7 52%, #e9fbf2 100%); border: 2px dashed #d6c4fb; border-radius: 18px; padding: 13px 18px; margin-bottom: 18px; }
        .adca-fun-left { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .adca-mascot { display: grid; place-items: center; width: 36px; height: 36px; border-radius: 50%; background: #fff; border: 2px solid #e1d4fc; font-size: 19px; }
        .adca-rozet-chip { background: #fff; border: 1.5px solid #d7c5fc; color: #6d28d9; padding: 5px 12px; border-radius: 999px; font-size: 12px; font-weight: 800; }
        .adca-fun-left small { color: #5f5678; font-size: 12px; font-weight: 600; }
        .adca-fun-stars { background: #fff; border: 1px solid #ebe2fc; color: #f59e0b; padding: 5px 12px; border-radius: 999px; font-size: 13px; letter-spacing: 4px; font-weight: 800; }

        .adca-notif-section { background: linear-gradient(180deg, #fffdf7 0%, #ffffff 100%); border: 2px dashed #f5d68a; }
        .adca-notif-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 12px; }
        .adca-notif-card { display: flex; align-items: center; gap: 11px; padding: 12px 14px; border-radius: 14px; }
        .adca-notif-card.acil { background: #fff0f4; border: 1.5px dashed #fda4af; color: #9f1239; }
        .adca-notif-card.uyari { background: #fff8db; border: 1.5px dashed #fcd34d; color: #92400e; }
        .adca-notif-card.bilgi { background: #eef5ff; border: 1.5px dashed #93c5fd; color: #1e40af; }
        .adca-notif-card.basari { background: #e9fbf2; border: 1.5px dashed #6ee7b7; color: #166534; }
        .adca-notif-icon { display: grid; place-items: center; width: 34px; height: 34px; border-radius: 11px; background: #fff; font-size: 18px; flex: none; }
        .adca-notif-card strong { display: block; font-size: 12.5px; font-weight: 800; }
        .adca-notif-card small { display: block; font-size: 11px; margin-top: 2px; opacity: 0.92; }

        .adca-percent-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; margin-bottom: 20px; }
        .adca-percent-card { background: #ffffff; border: 2px solid #e7e0fb; border-radius: 18px; padding: 16px 18px; box-shadow: 0 5px 16px rgba(60, 40, 110, 0.05); }
        .adca-percent-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 9px; }
        .adca-percent-top span { font-size: 13px; font-weight: 800; color: #362e4e; }
        .adca-percent-top strong { background: #f3ebff; color: #6d28d9; padding: 3px 10px; border-radius: 999px; font-size: 17px; font-weight: 900; }
        .adca-percent-card small { display: block; margin-top: 7px; color: #78708a; font-size: 11.5px; font-weight: 600; }
        .adca-track-sm { height: 8px; margin-top: 8px; }
        .adca-fill-purple { background: linear-gradient(90deg, #7c3aed, #ec4899, #f59e0b); }
        .adca-fill-mint { background: linear-gradient(90deg, #10b981, #06b6d4, #8b5cf6); }

        .adca-stats-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 22px; }
        .adca-stat-card { position: relative; background: #ffffff; border: 2px solid #e7e0fb; border-radius: 18px; padding: 16px 18px; box-shadow: 0 5px 16px rgba(60, 40, 110, 0.05); transition: transform 0.18s ease; }
        .adca-stat-card:hover { transform: translateY(-2px); }
        .adca-stat-card.stat-purple { background: linear-gradient(145deg, #f5efff, #ebe0ff); border-color: #d7c5fc; }
        .adca-stat-card.stat-pink { background: linear-gradient(145deg, #fff1f7, #ffe2ee); border-color: #fbc4dc; }
        .adca-stat-card.stat-yellow { background: linear-gradient(145deg, #fff9e3, #fff0c4); border-color: #f7dc8c; }
        .adca-stat-card.stat-green { background: linear-gradient(145deg, #ecfcf4, #d6f7e7); border-color: #a9e6c7; }
        .adca-corner-star { position: absolute; top: 11px; right: 13px; font-size: 14px; opacity: 0.8; }
        .adca-stat-label { display: block; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; color: #5b5270; margin-bottom: 6px; }
        .adca-stat-card strong { display: block; font-size: 28px; font-weight: 900; color: #241e38; line-height: 1.2; margin-bottom: 4px; }
        .adca-stat-card small { color: #6e6682; font-size: 12px; font-weight: 600; }

        .adca-section { background: #ffffff; border: 2px solid #ece6fb; border-radius: 20px; padding: 20px 22px; margin-bottom: 22px; box-shadow: 0 6px 20px rgba(55, 39, 91, 0.04); }
        .adca-section-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding-bottom: 14px; margin-bottom: 18px; border-bottom: 1.5px dashed #e9e2fa; }
        .adca-section-head h2 { color: #29223e; font-size: 18px; font-weight: 800; margin: 0 0 3px; padding: 0; border: 0; }
        .adca-section-head p { margin: 0; font-size: 13px; color: #756d88; }
        .adca-count-pill { background: #f2ebff; border: 1px solid #dfd2fc; color: #6d28d9; font-size: 12px; font-weight: 800; padding: 5px 12px; border-radius: 999px; white-space: nowrap; }
        .adca-mini-tag { background: #fff3d1; border: 1px solid #f7dc8c; color: #92400e; font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 999px; margin-left: 6px; }

        .adca-split-grid { display: grid; grid-template-columns: minmax(290px, 380px) minmax(0, 1fr); gap: 18px; align-items: start; }
        @media (max-width: 900px) { .adca-split-grid, .adca-percent-grid, .adca-stats-grid { grid-template-columns: 1fr; } }
        .adca-upcoming-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px; }
        .adca-panel-box { background: #fcfbff; border: 1.5px solid #ece6fb; border-radius: 16px; padding: 16px 18px; }
        .adca-panel-box h3 { color: #2b2442; font-size: 15px; font-weight: 800; margin: 0 0 12px; padding-bottom: 8px; border-bottom: 1px dashed #e6dff7; }
        .adca-form-clean p { margin: 0 0 12px; }
        .adca-form-clean label { font-weight: 700; font-size: 13px; color: #362e4e; }
        .adca-form-clean input[type="text"], .adca-form-clean input[type="date"], .adca-form-clean input[type="number"], .adca-form-clean select, .adca-form-clean textarea { width: 100%; margin-top: 6px; background: #ffffff; border: 1.5px solid #dfd6f5; border-radius: 10px; color: #241e38; padding: 7px 11px; }
        .adca-inline-form { display: inline-block; margin: 0; }

        .adca-course-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
        .adca-course-tile { border-radius: 15px; padding: 13px 15px; border: 1.5px solid #e4dbfb; }
        .adca-course-tile.tint-lavender { background: linear-gradient(150deg, #f5efff, #ebe0ff); border-color: #d7c5fc; }
        .adca-course-tile.tint-butter { background: linear-gradient(150deg, #fff9e3, #fff0c4); border-color: #f7dc8c; }
        .adca-course-tile.tint-rose { background: linear-gradient(150deg, #fff1f7, #ffe2ee); border-color: #fbc4dc; }
        .adca-course-tile.tint-mint { background: linear-gradient(150deg, #ecfcf4, #d6f7e7); border-color: #a9e6c7; }
        .adca-course-tile-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
        .adca-pct-pill { background: #ffffff; color: #6d28d9; font-size: 11px; font-weight: 900; padding: 3px 9px; border-radius: 999px; }
        .adca-tile-sub { display: block; margin-top: 4px; color: #5f5678; font-size: 11px; font-weight: 700; }
        .adca-tile-bottom { margin-top: 10px; }
        .adca-list-title { font-weight: 800; color: #28213d; font-size: 13.5px; }

        .adca-item-card { background: #faf8ff; border: 1.5px solid #ece6fb; border-left: 4px solid #7c3aed; border-radius: 12px; padding: 13px 15px; margin-bottom: 10px; }
        .adca-item-card.tint-lavender { background: linear-gradient(150deg, #f8f4ff, #ffffff); border-left-color: #7c3aed; }
        .adca-item-card.tint-butter { background: linear-gradient(150deg, #fffbeb, #ffffff); border-left-color: #f59e0b; }
        .adca-item-card.tint-rose { background: linear-gradient(150deg, #fff5fa, #ffffff); border-left-color: #ec4899; }
        .adca-item-card.tint-mint { background: linear-gradient(150deg, #f2fcf7, #ffffff); border-left-color: #10b981; }
        .adca-card-note { border-left-color: #8b5cf6; }
        .adca-card-odev { border-left-color: #f59e0b; }
        .adca-card-sinav { border-left-color: #ec4899; }
        .adca-summary-plan { background: linear-gradient(120deg, #f5efff, #fff2f8); border-color: #d8c6fc; border-left-color: #7c3aed; }
        .adca-card-sub { margin: 6px 0 8px; color: #433b5c; font-size: 13px; }
        .adca-note-body { margin: 8px 0 10px; color: #29223e; font-size: 13.5px; line-height: 1.55; }
        .adca-card-footer { display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; }
        .adca-card-actions { margin-top: 10px; padding-top: 10px; border-top: 1px dashed #e6dff7; display: flex; gap: 8px; flex-wrap: wrap; }
        .adca-topic-row { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 9px 0; border-top: 1px dashed #e9e2fa; margin-top: 8px; }
        .adca-item-header { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
        .adca-meta { font-size: 12px; color: #756d88; font-weight: 600; }
        .adca-pill-soft { background: #f2ebff; color: #6d28d9; font-size: 11px; font-weight: 800; padding: 3px 9px; border-radius: 999px; }
        .adca-empty { color: #6f6785; font-style: italic; margin: 4px 0; background: #faf8ff; border: 1.5px dashed #dcd2f5; padding: 14px; border-radius: 12px; text-align: center; }
        .adca-done-text { color: #0f766e; }
        .adca-badge { padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 800; letter-spacing: 0.03em; text-transform: uppercase; white-space: nowrap; }
        .adca-badge-odev { background: #fef3c7; color: #92400e; }
        .adca-badge-sinav { background: #fce7f3; color: #9d174d; }
        .adca-badge-done { background: #dcfce7; color: #166534; }
        .adca-badge-note { background: #ede9fe; color: #5b21b6; }
        .adca-progress-header { display: flex; justify-content: space-between; margin: 8px 0 6px; font-size: 13px; font-weight: 700; }
        .adca-progress-pct { color: #6d28d9; font-size: 15px; font-weight: 900; }
        .adca-progress-track { background: #ede9fe; height: 11px; border-radius: 999px; overflow: hidden; }
        .adca-progress-fill { height: 100%; border-radius: 999px; transition: width 0.3s ease; }
        .adca-footer { background: linear-gradient(120deg, #4c1d95, #831843); color: #f5f3ff; border-radius: 16px; padding: 14px 20px; margin-top: 10px; margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; font-size: 12.5px; }
        .adca-footer strong { color: #ffffff; }
        .adca-footer code { background: rgba(255, 255, 255, 0.16); color: #fef08a; padding: 2px 7px; border-radius: 6px; font-size: 12px; }
        .adca-wrap .button-primary { background: linear-gradient(120deg, #7c3aed, #db2777) !important; border: 0 !important; border-radius: 10px !important; font-weight: 700 !important; }
        .adca-wrap .button-primary:hover, .adca-wrap .button-primary:focus { filter: brightness(1.06); }
    </style>';
}
add_action('admin_head', 'adca_admin_styles');
