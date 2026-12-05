# pos-bridge (Rust)

برنامج محلي يعمل على حاسوب الكاشير ويستمع على `127.0.0.1:9100`:

| المسار | الوظيفة |
|---|---|
| `POST /print/receipt` | طباعة وصل (العربي يُرسم كصورة مع تشكيل صحيح) |
| `POST /drawer/open` | فتح درج النقود |
| `GET /scale/weight` | قراءة الميزان |
| `POST /display` | شاشة الزبون |
| `GET /status` | حالة الأجهزة |

المكتبات المقترحة: axum, tokio, serialport, image, ab_glyph, rustybuzz.
يقبل الطلبات من localhost فقط وبتوكن اقتران.
