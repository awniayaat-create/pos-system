# pos-bridge (Rust)

برنامج صغير يشتغل على حاسوب الكاشير ويستمع على `127.0.0.1:9100`. شاشة الكاشير بالمتصفح تكلمه
حتى تطبع الوصل وتفتح درج النقود وتقرأ الميزان.

**العربي بالوصل:** الطابعات الحرارية ما تعرف تشكّل الحروف العربية. لذلك المتصفح يرسم الوصل كصورة
(`modules/Receipts/resources/js/raster.js`) والجسر يحولها لنقاط ESC/POS (`GS v 0`) ويرسلها للطابعة.

| المسار | الوظيفة |
|---|---|
| `GET /status` | الاسم والإصدار والأجهزة المضبوطة |
| `POST /label` | `{ "image": "<PNG base64>", "width_mm": 40, "height_mm": 30, "gap_mm": 2, "copies": 5, "printer": "labels" }` (TSPL label printers; a receipt printer prints them on its roll) |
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

## الطابعات الشائعة بالعراق

حط `model` بقسم `[printer]` ويضبط العرض والقطّاعة وسرعة الإرسال وحده:

| `model` | الأجهزة | الورق | القطّاعة |
|---|---|---|---|
| `xprinter-80` | Xprinter XP-80C / XP-Q80 / XP-N160 | 80 مم | نعم |
| `xprinter-58` | Xprinter XP-58 | 58 مم | لا (يطلع الورق ويتقطع باليد) |
| `sunmi-80` | Sunmi T2، طابعات Sunmi السحابية NT311/NT312 | 80 مم | نعم |
| `sunmi-58` | Sunmi T2 mini، V2 Pro | 58 مم | لا |
| `generic` | أي طابعة ESC/POS ثانية | 80 مم | نعم |

**أجهزة Sunmi اليدوية (أندرويد):** شاشة الكاشير تشتغل بمتصفح الجهاز نفسه، فالطباعة تصير من زر
الطباعة بالمتصفح عبر خدمة الطباعة المدمجة بالجهاز (Sunmi Print Service). خلي عرض الوصل 58 مم
من الإعدادات ← الوصل.

**درج النقود** يتوصل بالطابعة (منفذ RJ11). إذا ما انفتح، غيّر `drawer_pin` من 0 إلى 1.

قائمة تجربة الأجهزة خطوة بخطوة: `docs/hardware-checklist.ar.md`.

## الأمان
- يستمع على 127.0.0.1 فقط.
- `allowed_origins` يحدد المواقع المسموح لها تكلمه، و`token` اختياري (يُرسل بالترويسة `X-Bridge-Token`).
- يرد على طلبات Chrome الخاصة بالشبكة المحلية (`Access-Control-Allow-Private-Network`).

## الاختبارات

```bash
cargo test
cargo clippy --all-targets -- -D warnings
```
