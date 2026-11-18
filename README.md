# ازدهار — نظام جدولة واعتماد الكرييتفس

نظام داخلي لإدارة خطة نزول الكرييتفس لكل عميل، ودورة الاعتماد (إرسال ← موافقة/رفض ← نشر).

- التقنية: Laravel 12 + Livewire 3 + Tailwind، وقاعدة بيانات MySQL.
- الاستضافة: Hostinger (Premium) على `ezdhar.upgradecp.com`.
- القرارات والقواعد المتفق عليها: [`CLAUDE.md`](CLAUDE.md).

## تشغيل محلي

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

الدخول: `kholoudmahmoud121@gmail.com` / `12345678` (هيطلب تغيير كلمة المرور).

خطوات الرفع على Hostinger هتتضاف هنا في المرحلة السادسة.
