بستهٔ انتقال داشبورد پتی‌کش

مبنای بسته، آخرین مخزن پیوست‌شده (۲۸ دسامبر ۲۰۲۶) است. فایل‌های زیر را در ریشهٔ مخزن جایگزین کنید:
- src/views/DashboardView.vue
- src/components/dashboard/DashboardCard.vue
- l10n/en.json
- l10n/fa.json
- l10n/en.js
- l10n/fa.js
- specs/001-pettycash-v1-core/tasks.md
- docs/frontend-redesign/proposals/001-dashboard-page-redesign/dashboard-preview.png

پوستهٔ برنامه و جدول نقش‌محور مسیرها استفاده می‌شوند؛ فایل‌های AppRoot.vue و AppNavigation.vue را جایگزین نکنید.
شاخص‌های واقعی همچنان از داده‌های سرور می‌آیند؛ اعداد تصویر پیش‌نمایش فقط نمونه هستند.
در فهرست کارها، T453 افزوده شده و تا ثبت آزمون‌های متمرکز و تصویر مرور نهایی باز می‌ماند.

پس از انتقال، در ریشهٔ پروژه این دستور را اجرا کنید:

npm run build

ساخت و آزمون‌ها روی این بسته اجرا نشده‌اند، چون این محیط به وابستگی‌های نصب‌شدهٔ مخزن زنده دسترسی ندارد.
