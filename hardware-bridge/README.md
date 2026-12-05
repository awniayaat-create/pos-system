# pos-bridge (Rust)

برنامج صغير يشتغل على حاسوب الكاشير ويستمع على `127.0.0.1:9100`. شاشة الكاشير بالمتصفح تكلمه
حتى تطبع الوصل وتفتح درج النقود وتقرأ الميزان.

**العربي بالوصل:** الطابعات الحرارية ما تعرف تشكّل الحروف العربية. لذلك المتصفح يرسم الوصل كصورة
(`modules/Receipts/resources/js/raster.js`) والجسر يحولها لنقاط ESC/POS (`GS v 0`) ويرسلها للطابعة.

| المسار | الوظيفة |
|---|---|
| `GET /status` | الاسم والإصدار والأجهزة المضبوطة |
| `POST /print` | `{ "image": "<PNG base64>", "cut": true, "open_drawer": false }` |
| `POST /drawer` | فتح درج النقود (عبر الطابعة) |
| `GET /scale` | `{ "grams": 1250, "stable": true }` |

## التشغيل

```bash
cargo build --release                 # أو --features scale لدعم الميزان
cp bridge.example.toml target/release/bridge.toml
./target/release/pos-bridge
```

على ويندوز: `pos-bridge.exe` مع `bridge.toml` بنفس المجلد، ويمكن تشغيله كخدمة (NSSM أو Task Scheduler عند الدخول).

## الأمان
- يستمع على 127.0.0.1 فقط.
- `allowed_origins` يحدد المواقع المسموح لها تكلمه، و`token` اختياري (يُرسل بالترويسة `X-Bridge-Token`).
- يرد على طلبات Chrome الخاصة بالشبكة المحلية (`Access-Control-Allow-Private-Network`).

## الاختبارات

```bash
cargo test
cargo clippy --all-targets -- -D warnings
```
