# Akıllı Ders ve Çalışma Asistanı

İçerik Yönetim Sistemleri dersi kapsamında geliştirilen, öğrencilerin derslerini, notlarını, ödevlerini, sınavlarını ve sınava yönelik çalışma planını WordPress paneli üzerinden yönetmesini sağlayan özel eklenti.

## Özellikler
- **İlişkisel MySQL Tabloları (`$wpdb` + `dbDelta`):** Dersler, notlar, ödevler, sınavlar ve çalışma planı konuları için ayrı tablolar ve ders silindiğinde bağlı kayıtların temizlenmesi
- **İki Sütunlu Modüler Yönetim Paneli:** Özet metrik kartları, yaklaşan ödev/sınav listesi ve kalan gün etiketleri
- **Tam İşlem Akışı:** Ekleme, silme, ödev/konu tamamlama, geri alma ve plan sıfırlama desteği
- **Akıllı Çalışma Planı:** Sınav tarihine ve günlük çalışma saatine göre konuların günlere dağıtılması ve ilerleme yüzdesi takibi
- **Güvenlik ve Temizlik:** `nonce` doğrulaması, `wp_safe_redirect`, `admin_notices` bildirimleri, `[akilli_ders_asistani]` kısa kodu ve `uninstall.php` kaldırma temizliği

## Kurulum
1. Eklenti klasörünü `wp-content/plugins/akilli-ders-asistani` dizinine kopyalayın.
2. WordPress yönetim panelinde **Eklentiler** menüsünden **Akıllı Ders ve Çalışma Asistanı** eklentisini etkinleştirin.
3. **Ders Asistanı** ve **Çalışma Planım** menülerinden kayıtlarınızı ve planınızı oluşturmaya başlayın.    