# Analytics Platform

HTML5, CSS, JavaScript, PHP 8.3 ve MySQL 8.4 üzerine kurulmuş ilk sürüm. Dashboard canlı yenileme, zaman aralıkları, kaynak, oturum ve olasılıksal risk görünümü sağlar.

## Çalıştırma

1. `.env.example` dosyasından `.env` oluşturun ve güçlü bir `IP_HASH_SALT` kullanın.
2. MySQL’i başlatın: `docker compose up -d mysql`
3. `database/schema.sql` dosyasını MySQL’e uygulayın.
4. Bir PHP sunucusunda proje klasörünü servis edin: `php -S 0.0.0.0:8080`
5. Dashboard’u `http://localhost:8080/index.html` adresinde açın.

## Test veri örneği

1. MySQL’e bir site ekleyin:

```sql
INSERT INTO analytics_sites (name, public_key)
VALUES ('Test Sitesi', '0123456789abcdef0123456789abcdef');
```

2. `tracking/snippet.html` içindeki URL ve anahtarı ayarlayın.
3. İzleyiciyi hedef sitenin `<head>` bölümüne ekleyin.

## Önemli sınırlar

- Bot/insan ayrımı olasılıksal risk puanıdır; tek başına kesin karar değildir.
- IP tek başına insan doğrulaması için kullanılmaz.
- Arama kelimesi yönlendiren sitenin paylaşmadığı sürece görünmez.
- Google Ads engelleme/performans garantisi sunulmaz.
- Harita yalnızca yaklaşık konum toplama düzeyinde kullanılmalıdır.
- Üretimde dashboard oturum kimlik doğrulaması, takip consent, veri saklama ve silme süreçleri eklenmelidir.
