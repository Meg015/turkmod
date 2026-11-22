<?php

declare(strict_types=1);

use App\Core\Database\Migration;
use App\Core\DatabaseConnection;

return new class implements Migration
{
    private const DRAFTS = [
        'about' => [
            'description' => 'Türk Mod, Euro Truck Simulator 2, American Truck Simulator, Farming Simulator ve diğer simülasyon oyunları için Türkçe bir mod paylaşım topluluğudur.',
            'html' => <<<'HTML'
<p>Türk Mod, simülasyon oyunlarına ilgi duyan oyuncuları ve mod geliştiricilerini bir araya getiren Türkçe bir topluluktur. Euro Truck Simulator 2, American Truck Simulator, Farming Simulator 25 ve BeamNG.drive gibi oyunlar için araç, harita, ekipman ve görsel düzenleme modlarını keşfedebilirsiniz.</p>
<h3>Aradığınız modu bulun</h3>
<p>Oyun kategorilerinden başlayabilir veya arama alanına modun adını yazabilirsiniz. Bir modu denemeden önce konu açıklamasında belirtilen oyun sürümüne, gerekli ek paketlere ve kurulum adımlarına bakın. Yorumlarda diğer oyuncuların deneyimlerini okuyabilir, kendi deneyiminizi ve karşılaştığınız sorunları paylaşabilirsiniz.</p>
<h3>Topluluğa katkı verin</h3>
<p>Yayınlama hakkına sahip olduğunuz bir çalışmayı <a href="{{upload_topic}}">Mod Yükle</a> bölümünden paylaşabilirsiniz. Mod yapımcılarını ve katkıda bulunanları belirtmeniz, açık kurulum bilgisi eklemeniz ve bağlantıları güncel tutmanız oyuncuların işini kolaylaştırır.</p>
<h3>Bize ulaşın</h3>
<p>Önerileriniz, destek talepleriniz, iş birliği ve telif bildirimleriniz için <a href="{{contact}}">İletişim formunu</a> kullanabilirsiniz.</p>
HTML,
        ],
        'faq' => [
            'description' => 'Türk Mod’da mod indirme ve paylaşma, kırık bağlantı bildirme, oyun sürümü uyumluluğu ve üyelik hakkında sık sorulan sorular.',
            'html' => <<<'HTML'
<h3>Aradığım modu nasıl bulurum?</h3>
<p>Oyunun kategorisine gidin veya modun adını site aramasına yazın. Konu açıklamasında oyun sürümünü, varsa gerekli ek paketleri ve kurulum notlarını kontrol edin.</p>
<h3>Modu nasıl indiririm?</h3>
<p>Mod sayfasındaki indirme bölümünü açın ve ekrandaki adımları izleyin. Bağlantıyı görmek için giriş yapmanız gerekebilir. Bir dış bağlantıya geçmeden önce ekranda gösterilen hedef alan adını kontrol edin.</p>
<h3>İndirme bağlantısı çalışmıyorsa ne yapabilirim?</h3>
<p>Mod sayfasındaki bildirim seçeneğinden <strong>Bozuk / Kırık Link</strong> nedenini seçin. Sayfada birden fazla indirme bağlantısı varsa hangisinin açılmadığını belirtin. Bildirim seçeneğine erişemezseniz konu adresini <a href="{{contact}}">İletişim formu</a> üzerinden gönderebilirsiniz.</p>
<h3>Mod oyun sürümümle uyumlu mu?</h3>
<p>Mod açıklamasındaki desteklenen sürümü ve gerekli paketleri kendi kurulumunuzla karşılaştırın. Sürüm bilgisi yoksa konuya oyunun tam sürümünü yazarak sorabilirsiniz. Bir modun çalışması oyun sürümüne, diğer etkin modlara ve kurulum sırasına bağlı olabilir.</p>
<h3>Kendi modumu nasıl paylaşırım?</h3>
<p>Hesabınızla giriş yapıp <a href="{{upload_topic}}">Mod Yükle</a> bölümünü açın. Oyun kategorisini seçin ve açıklamayı, sürüm bilgisini, yapımcı bilgisini, görselleri ve indirme bağlantısını ekleyin. Gönderiniz incelemeye alınabilir. Yalnızca yayınlama hakkına sahip olduğunuz içerikleri gönderin.</p>
<h3>Şifremi unuttum. Hesabıma nasıl erişirim?</h3>
<p><a href="{{forgot_password}}">Şifremi Unuttum</a> sayfasında hesabınıza kayıtlı e-posta adresini kullanın. E-posta gelmezse gereksiz posta klasörünü kontrol edin. Hesabınız yoksa <a href="{{register}}">Kayıt Ol</a> sayfasından üyelik oluşturabilirsiniz.</p>
<h3>Telif bildirimi veya başka bir destek talebini nereye gönderebilirim?</h3>
<p><a href="{{contact}}">İletişim formunda</a> talebinize uygun kategoriyi seçin. Hak sahibi veya yetkili temsilcisi olarak izinsiz paylaşım bildiriyorsanız <strong>DMCA &amp; Telif</strong> kategorisini kullanın ve ilgili Türk Mod sayfasının adresini ekleyin.</p>
HTML,
        ],
        'dmca' => [
            'description' => 'Türk Mod’daki izinsiz mod, görsel veya indirme bağlantıları hakkında telif hakkı ihlali bildirimi gönderin.',
            'html' => <<<'HTML'
<p>Türk Mod’da telif hakkınızın ihlal edildiğini düşünüyorsanız, hak sahibi veya hak sahibinin yetkili temsilcisi olarak inceleme talep edebilirsiniz. Bildirim yolu, modların yanı sıra sayfada kullanılan görselleri ve dosyaya yönlendiren bağlantıları da kapsar.</p>
<h3>Bildirim nasıl gönderilir?</h3>
<p><a href="{{contact}}">İletişim formunu</a> açın ve <strong>DMCA &amp; Telif</strong> kategorisini seçin. Her içerik için incelenmesini istediğiniz Türk Mod sayfasının tam adresini belirtin.</p>
<ul>
<li>Adınız veya kuruluşunuzun adı ve size ulaşabileceğimiz e-posta adresi.</li>
<li>Hak sahibi adına başvuruyorsanız yetkinizi açıklayan bilgi.</li>
<li>Telif hakkına konu olan eserin adı ve kısa açıklaması. Varsa eserin özgün yayın adresi veya hak sahipliğini gösteren kaynak.</li>
<li>İhlal iddiasına konu olan sayfanın adresi ve hangi dosya, görsel veya bağlantının izinsiz kullanıldığının açıklaması.</li>
<li>Kullanıma hak sahibi veya temsilcisi tarafından ya da kanun uyarınca izin verilmediğine iyi niyetle inandığınıza dair beyanınız. Bildirimin doğru olduğunu ve hak sahibi veya onun adına işlem yapmaya yetkili olduğunuzu belirtin.</li>
<li>Bildirimi imzalayan kişinin adı ve elektronik imzası olarak yazdığı tam adı.</li>
</ul>
<h3>Bildirimden sonra ne olur?</h3>
<p>Bildirim, gönderdiğiniz sayfa adresleri ve açıklamalar üzerinden değerlendirilir. İnceleme için ek bilgi gerekirse formda verdiğiniz e-posta adresinden size ulaşılabilir. İnceleme sonucunda ilgili bağlantı veya içerik kaldırılabilir ya da erişimi kısıtlanabilir.</p>
<p>Paylaşımınıza ilişkin bir işlem yapıldığını ve içeriği yayınlama hakkınız olduğunu düşünüyorsanız aynı form üzerinden kararın dayandığı sayfa adresini ve izin veya lisansınızı gösteren bilgileri iletebilirsiniz.</p>
HTML,
        ],
        'privacy' => [
            'description' => 'Türk Mod’da kişisel verilerin hangi amaçlarla işlendiğini, çerez kullanımını ve verilerinizle ilgili başvuru yollarını öğrenin.',
            'html' => <<<'HTML'
<p>Bu politika, Türk Mod’u ziyaret ettiğinizde, üye olduğunuzda veya site üzerinden iletişim kurduğunuzda hangi bilgilerin işlenebildiğini ve bunlarla ilgili taleplerinizi nasıl iletebileceğinizi açıklar.</p>
<h3>Hangi bilgiler hangi amaçlarla işlenir?</h3>
<ul>
<li><strong>Üyelik ve profil.</strong> Kullanıcı adı, e-posta adresi ve eklediğiniz profil bilgileri hesabınızı oluşturmak, oturumunuzu yönetmek ve hesabınızı kurtarmanıza yardımcı olmak için kullanılır. Parolalar, tek yönlü özetleri alınarak saklanır.</li>
<li><strong>İçerik ve site içi işlemler.</strong> Mod paylaşımları, yorumlar, özel mesajlar ve bildirim tercihleri ilgili özellikleri sunmak ve site kurallarını uygulamak için işlenebilir. Yayınlanan konu ve yorumlar ziyaretçilere görünebilir. Profilinizde gösterilen bilgileri profil gizliliği ayarlarından yönetebilirsiniz.</li>
<li><strong>Destek ve bildirimler.</strong> İletişim formuna yazdığınız ad, e-posta adresi, konu ve mesaj, talebinizi değerlendirmek ve gerektiğinde yanıt vermek için kullanılır.</li>
<li><strong>Teknik kayıtlar.</strong> IP adresi, tarayıcı bilgisi ve işlem kayıtları oturumları korumak, kötüye kullanımı önlemek ve teknik sorunları incelemek için işlenebilir.</li>
</ul>
<h3>Çerezler ve analiz</h3>
<p>Oturumun açık kalması, güvenlik kontrolleri ve bazı site tercihlerinin hatırlanması için çerezler veya benzer tarayıcı depolama yöntemleri kullanılabilir. Google Analytics etkin olduğunda, ziyaretler ve sayfa etkileşimleri site kullanımını ölçmek için analiz edilebilir. Tarayıcınızın ayarlarından çerezleri yönetebilirsiniz. Oturum çerezlerini engellerseniz giriş ve üyelik gerektiren bazı özellikler çalışmayabilir.</p>
<h3>Hizmet sağlayıcılar ve dış bağlantılar</h3>
<p>Barındırma, e-posta gönderimi ve analiz gibi hizmetlerin sunulması için ilgili hizmet sağlayıcıları bu işlemlerde kullanılan verilere erişebilir. Mevzuat gerektirdiğinde ilgili bilgiler yetkili mercilerle paylaşılabilir. Bir indirme bağlantısıyla başka bir siteye geçtiğinizde, o sitedeki işlemler o hizmetin gizlilik koşullarına tabidir.</p>
<h3>Saklama ve başvuru</h3>
<p>Saklama süresi, verinin işlenme amacı, güvenlik ihtiyaçları ve yasal yükümlülüklere göre değişebilir. 6698 sayılı Kişisel Verilerin Korunması Kanunu kapsamında verilerinizin işlenip işlenmediğini öğrenme, işlenmişse bilgi isteme, düzeltilmesini talep etme ve koşulları oluştuğunda silinmesini veya yok edilmesini isteme hakkınız vardır. Kişisel verilerinizle ilgili taleplerinizi <a href="{{contact}}">İletişim formu</a> üzerinden iletebilirsiniz. Başvurunuzda şifrenizi veya gereksiz kişisel bilgileri paylaşmayın.</p>
HTML,
        ],
        'terms' => [
            'description' => 'Türk Mod’da üyelik, mod ve yorum paylaşımı, telif hakları, indirme bağlantıları ve içerik moderasyonu için geçerli kullanım koşulları.',
            'html' => <<<'HTML'
<p>Bu koşullar, Türk Mod’u ziyaret ettiğinizde, hesap oluşturduğunuzda, içerik paylaştığınızda veya site üzerinden bir indirme bağlantısını kullandığınızda geçerlidir.</p>
<h3>Hesabınız ve topluluk kuralları</h3>
<p>Kayıt ve destek işlemlerinde doğru bilgi verin. Parolanızı gizli tutun ve hesabınıza izinsiz erişim şüphesinde <a href="{{contact}}">İletişim formu</a> üzerinden bize ulaşın. Yorumlarda ve özel mesajlarda konuya uygun, saygılı bir dil kullanın. Spam, taciz, tehdit, dolandırıcılık ve başkalarının kişisel bilgilerinin izinsiz paylaşılması yasaktır.</p>
<h3>Mod ve diğer içeriklerin paylaşımı</h3>
<p>Başka bir yapımcıya ait bir mod, görsel veya dosyayı ancak lisansı ya da hak sahibinin izni yeniden paylaşıma izin veriyorsa yayınlayın. Yapımcıyı ve varsa özgün kaynağı belirtin. İçeriğin oyun sürümünü ve gerekli paketleri doğru yazın. Zararlı dosya, korsan oyun, yanıltıcı indirme bağlantısı ve yasa dışı içerik paylaşmayın.</p>
<p>İçeriği göndererek Türk Mod’un bu içeriği sitede yayınlamak, görüntülemek ve yönetmek için kullanmasına izin verirsiniz. İçerik üzerindeki telif hakları hak sahiplerinde kalır. Bir modu indirebilmeniz, onu başka yerde yeniden dağıtma hakkı vermez. Yeniden paylaşım için ilgili lisans veya izin koşullarını kontrol edin.</p>
<h3>İndirmeler ve dış bağlantılar</h3>
<p>Bazı indirme bağlantıları üçüncü taraf dosya barındırma sitelerine yönlendirir. Bu sitelerde kendi kullanım koşulları geçerli olabilir. Bir modu kurmadan önce oyun sürümüyle uyumunu ve indirme kaynağını kontrol edin. Oyun kayıtlarınızı yedekleyin ve dosyaları açmadan önce tarayın.</p>
<h3>İçerik inceleme ve bildirimler</h3>
<p>Türk Mod, site kurallarını ihlal eden içerikleri düzenleyebilir, kaldırabilir veya görünürlüğünü kısıtlayabilir. İhlalin niteliğine göre ilgili hesabın bazı özelliklere erişimi sınırlandırılabilir. Bir içerik veya moderasyon işlemi hakkında bilgi vermek için ilgili sayfanın adresiyle birlikte <a href="{{contact}}">İletişim formunu</a> kullanabilirsiniz. Telif başvurularında <strong>DMCA &amp; Telif</strong> kategorisini seçin.</p>
HTML,
        ],
    ];

    public function name(): string
    {
        return '2026_11_22_0002_fill_default_static_pages';
    }

    public function up(PDO $pdo): void
    {
        $links = $this->linkReplacements($pdo);
        $update = $pdo->prepare("
            UPDATE static_pages
            SET body_html = :body_html,
                meta_description = CASE WHEN TRIM(meta_description) = '' THEN :meta_description ELSE meta_description END,
                status = 'published',
                published_at = COALESCE(published_at, CURRENT_TIMESTAMP),
                show_in_footer = 0,
                sitemap_include = 0,
                updated_at = CURRENT_TIMESTAMP
            WHERE system_key = :system_key AND status = 'draft'
              AND TRIM(REPLACE(REPLACE(REPLACE(body_html, CHAR(9), ''), CHAR(10), ''), CHAR(13), '')) = ''
        ");

        foreach (self::DRAFTS as $key => $draft) {
            $update->execute([
                'body_html' => strtr($draft['html'], $links),
                'meta_description' => $draft['description'],
                'system_key' => $key,
            ]);
        }
    }

    public function down(PDO $pdo): void
    {
        // Keep page content and publication state when removing this migration from the ledger.
    }

    /** @return array<string, string> */
    private function linkReplacements(PDO $pdo): array
    {
        $config = DatabaseConnection::getEnvConfig();
        $basePath = rtrim((string) parse_url((string) ($config['APP_URL'] ?? ''), PHP_URL_PATH), '/');
        $settings = function_exists('getAdminSettings') ? getAdminSettings($pdo) : [];
        $paths = function_exists('routePublicStaticPathSettings') ? routePublicStaticPathSettings($pdo, $settings) : [];
        $defaults = [
            'contact' => 'iletisim',
            'register' => 'kayit',
            'forgot_password' => 'sifremi-unuttum',
            'upload_topic' => 'konu-yukle',
        ];

        $replacements = [];
        foreach ($defaults as $route => $defaultPath) {
            $path = $basePath . '/' . ($paths[$route] ?? $defaultPath);
            $url = function_exists('routeApplyTrailingSlash') ? routeApplyTrailingSlash($path, $settings) : $path . '/';
            $replacements['{{' . $route . '}}'] = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        }

        return $replacements;
    }
};
