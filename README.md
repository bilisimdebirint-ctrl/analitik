# Analytics Platform

HTML5, CSS, JavaScript, PHP 8.3 ve MySQL 8.4 ile geliştirilmiş analytics platformu. Temel koruma sürümü oturum tabanlı dashboard girişini, CSRF korumasını, origin allowlist’i, toplayıcı hız sınırını, HMAC IP ayrımını ve veri saklama yordamını içerir.

## Veritabanı kurulumu

Aşağıdaki SQL dosyalarını sırayla uygulayın:

```bash
mysql -u root -p analytics < database/schema.sql
mysql -u root -p analytics < database/security.sql
mysql -u root -p analytics < database/retention.sql
```

`database/seed.sql` dosyasını, içerisindeki parola hash’i güvenli bir şekilde oluşturup değiştirdikten sonra uygulayın:

```bash
mysql -u root -p analytics < database/seed.sql
```

Bcrypt örneği yerine PHP CLI ile güvenli parola hash’i üretin:

```bash
php -r 'echo password_hash("GüçlüEnAz12KarakterParola", PASSWORD_ARGON2ID), PHP_EOL;'
```

## Güvenli kurulum

1. `.env.example` dosyasını `.env` olarak kopyalayın ve sırları üretime özgü değerlerle değiştirin.
2. Ayrıcalığı düşük MySQL kullanıcısı oluşturun; yalnızca gerekli tablolar üzerinde işlem yetkisi verin.
3. `analytics_allowed_origins` tablosuna izlenen sitelerin tam origin değerlerini ekleyin. Örnek: `https://example.com`.
4. PHP oturum çerezini HTTPS altında Secure, HttpOnly ve Lax/SameSite ile ayarlayın.
5. `TRUSTED_PROXY_IPS` değerine yalnızca güvenilen ters proxy/CDN IP adreslerini ekleyin.
6. Saklama yordamını cron veya MySQL event scheduler ile düzenli çalıştırın.

## Çalıştırma

```bash
docker compose up -d mysql
php -S 127.0.0.1:8080
```

- Giriş: `http://127.0.0.1:8080/login.html`
- Dashboard: `http://127.0.0.1:8080/index.html`

`index.html` oturum doğrulaması yapar; oturum yoksa otomatik olarak giriş sayfasına yönlendirilir.

## Temel koruma kapsamı

- Oturum tabanlı yönetici giriş ve çıkışı
- CSRF token kontrolleri
- Origin allowlist
- Hız sınırlama
- UUID doğrulama
- HMAC ile IP hash’leme
- Başarısız giriş kilitleme
- Audit ve giriş denemesi kayıtları
- Düzenli veri saklama yordamı

## Üretim sınırları

Bu sürüm çevrim içi bot saldırılarını tamamen engellemez. Üretimde CDN/WAF, TLS, backup, merkezi günlükleme, ters proxy doğrulaması ve gizli sır yönetimi kullanılmalıdır.
