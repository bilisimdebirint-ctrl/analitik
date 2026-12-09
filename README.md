# Analytics Platform

HTML5, CSS, JavaScript, PHP 8.3 ve MySQL 8.4 ile geliştirilmiş analytics platformu. Temel koruma sürümü; oturum tabanlı yönetici girişini, CSRF korumasını, origin allowlist’i, toplayıcı için hız sınırını, HMAC tabanlı IP ayrımını ve veri saklama SQL yordamını içerir.

## Güvenli kurulum

1. `.env.example` dosyasını `.env` olarak kopyalayın ve tüm sırları üretime özgü değerlerle değiştirin.
2. Ayrıcalığı düşük MySQL kullanıcısı oluşturun; yalnızca gerekli tablolar üzerinde CRUD yetkisi verin.
3. `database/schema.sql` ve `database/security.sql` dosyalarını uygulayın.
4. `analytics_allowed_origins` tablosuna izlenen sitelerin tam origin değerlerini ekleyin. Örnek: `https://example.com`.
5. PHP oturum çerezini HTTPS altında güvenli ve HttpOnly olarak ayarlayın.
6. `TRUSTED_PROXY_IPS` değerine yalnızca gerçekten güvenilen ters proxy/CDN IP adreslerini ekleyin.
7. `database/retention.sql` içindeki saklama yordamını cron/event scheduler üzerinden düzenli çalıştırın.

## İlk yöneticiyi oluşturma

Aşağıdaki PHP komutuyla uzun ve rastgele bir parola oluşturup kullanıcı ekleyin:

```php
password_hash('GüçlüEnAz12KarakterParola', PASSWORD_ARGON2ID)
```

Sonucu `analytics_admin_users` tablosuna uygulayın. İlk kurulumda kullanıcı oluşturmayı güvenli CLI komutuyla yapmak önerilir.

## Çalıştırma

```bash
docker compose up -d mysql
php -S 0.0.0.0:8080
```

Dashboard: `http://localhost:8080/login.html`  
Ana paneli canlıya almak için oturum açın.

## Temel koruma kapsamı

- Ziyaretçi ve oturum kimlikleri UUID sürüm 4 doğrulamasıyla kontrol edilir.
- Toplayıcı, 32 karakterlik site anahtarı ve origin allowlist ile doğrulanır.
- Aynı anahtar/IP çiftine dakikada uygulanabilir istek sınırı vardır.
- IP değerleri yalnızca HMAC ile anahtarlı hash olarak saklanır.
- Yönetici oturumunda CSRF token’ı ve oturum yenileme uygulanır.
- Başarısız girişler sınırlanır ve giriş denemeleri kayıt altına alınır.
- Risk puanı açıklanabilir sinyallerden oluşur; IP tek başına kesin bot kararı değildir.

## Üretim sınırları

Bu sürüm çevrim içi bot saldırılarını tamamen engellemez. Üretimde CDN/WAF, TLS, güvenli oturum ayarları, backup, izleme ve merkezi günlükleme kullanılmalıdır.
