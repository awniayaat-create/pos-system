# رفع نقطة POS على أمازون (Lightsail)

سيرفر واحد يشغّل كل شي: البرنامج، وقاعدة البيانات MySQL، والمهام بالخلفية، وشهادة HTTPS المجانية.
السعر حسب صفحة أمازون: حوالي 12 دولار شهريًا لسيرفر 2GB. ([الأسعار](https://aws.amazon.com/lightsail/pricing))

## 1. أنشئ السيرفر
1. افتح [Lightsail](https://lightsail.aws.amazon.com) واضغط **Create instance**.
2. المنطقة (Region): اختر الأقرب للعراق، مثل **Frankfurt** أو **Bahrain (me-south-1)** إذا متاحة بحسابك.
3. النظام: **Linux/Unix** ← **OS Only** ← **Ubuntu 24.04 LTS**.
4. الخطة: **2 GB RAM** (الأصغر منها تبطّئ البناء).
5. اسم السيرفر مثلًا `nuqta-pos`، ثم **Create instance**.

## 2. ثبّت عنوان IP وافتح المنافذ
1. من تبويب **Networking** بالسيرفر: **Attach static IP** (مجاني ما دام مربوط بالسيرفر).
2. بنفس الصفحة، تحت **IPv4 Firewall**: أضف قاعدة **HTTPS (443)**. منفذ HTTP (80) والـ SSH مفتوحين أصلًا.

## 3. اربط الدومين (اختياري لكن مُستحسن)
عند مزوّد الدومين، أضف سجل **A** مثل `pos.example.com` يشير لعنوان الـ static IP.
بدون دومين يشتغل النظام على `http://<IP>` بدون HTTPS، ووضع عدم الاتصال بالكاشير يحتاج HTTPS.

## 4. مفتاح قراءة للمستودع
المستودع خاص، فالسيرفر يحتاج مفتاح قراءة فقط:
GitHub ← Settings ← Developer settings ← **Fine-grained tokens** ← Generate new token:
- Repository access: **Only select repositories** ← `pos-system`
- Permissions ← Repository ← **Contents: Read-only**

## 5. الأمر الواحد
من Lightsail اضغط **Connect using SSH**، والصق هذا السطر بعد ما تبدّل `TOKEN` والدومين والإيميل:

```bash
git clone https://TOKEN@github.com/awniayaat-create/pos-system.git ~/nuqta && sudo bash ~/nuqta/deploy/aws/install.sh pos.example.com --email=you@example.com
```

- بدون دومين: احذف `pos.example.com` من السطر.
- تريد متجر تجريبي بدل حساب فارغ؟ بدّل `--email=...` بـ `--demo`.

أول مرة ياخذ 5 إلى 10 دقائق. بالنهاية يطبع الرابط، وإيميل المالك، وكلمة سر مؤقتة. **احفظها وغيّرها بعد أول دخول.**

## بعد التنصيب
- **التحديث لنسخة جديدة:** `cd ~/nuqta && git pull && sudo bash deploy/aws/install.sh`
- **النسخ الاحتياطي:** نسخة يومية من قاعدة البيانات الساعة 3:30 بـ `/var/backups/nuqta`، وتنحفظ آخر 14 يوم.
  ولحماية أقوى فعّل **Automatic snapshots** من تبويب Snapshots بـ Lightsail.
- **السجلات:** `cd ~/nuqta/deploy/aws && sudo docker compose logs -f app`
- **نسيت كلمة سر المالك:** `cd ~/nuqta/deploy/aws && sudo docker compose exec app php artisan pos:owner you@example.com`
- **زين كاش:** أضف `ZAINCASH_*` بملف `deploy/aws/.env`، ثم شغّل أمر التحديث.

## شنو يشتغل على السيرفر
| الخدمة | الدور |
|---|---|
| `app` | nginx + PHP 8.3: الموقع والـ API (وينفذ الـ migrations عند كل تشغيل) |
| `worker` | المهام بالخلفية: واتساب، إشعارات تطبيقات التوصيل |
| `scheduler` | المجدولات: تذكير الديون، مزامنة الفروع |
| `db` | MySQL 8.4 |
| `caddy` | HTTPS تلقائي من Let's Encrypt |
