# Universal College · Ирц бүртгэл

Монгол, English интерфэйстэй PHP 8.3+ / MySQL 8 веб систем. Нийтийн нүүр хуудас болон нэвтрэх хуудас `public/` дотор байна. Ажилтны хэсэг сервер дээр эрх шалгана. [English installation and operations](README.en.md)

## VS Code-оос гараар асаах

Төслийн хавтсыг VS Code-д нээгээд **Terminal → Run Task… → Ирц бүртгэл | Туршилтын сайтыг асаах**-ыг сонгоно. Эсвэл PowerShell терминалд `.\scripts\start-local.cmd` командыг ажиллуулна.

[Нэвтрэх хуудас](http://127.0.0.1:8080/?p=login) руу орно. Веб серверийг зогсоохдоо ажиллаж буй терминалд `Ctrl+C` дарна. Туршилтын MySQL сервер дараагийн удаа дахин ашиглахад бэлэн үлдэнэ.

Туршилтын даалгавар энэ компьютерт бэлдсэн PHP WebAssembly орчин болон зохиомол мэдээлэлтэй санг ашиглана. Өөр компьютерт эсвэл түр орчин устсан үед доорх суулгах зааврыг дагаж, **Ирц бүртгэл | PHP серверийг асаах (.env)** даалгавраар ажиллуулна.

Утас, компьютерээ нэг Wi-Fi-д холбоно. Өмнөх веб сервер ажиллаж байвал терминалд нь `Ctrl+C` дарна. Дараа нь **Terminal → Run Task… → Ирц бүртгэл | Wi-Fi-аар асаах**-ыг сонгох эсвэл `.\scripts\start-local.cmd --lan` гэж ажиллуулна. Терминалд гарсан холбоосыг утасныхаа браузерт нээнэ. Wi-Fi хаягийг автоматаар олж чадахгүй бол `ipconfig`-оос харсан IPv4 хаягийг `--lan`-ийн дараа бичнэ. Windows Firewall зөвшөөрөл асуувал итгэлтэй хувийн сүлжээнд л зөвшөөрнө. Энэ горим HTTP ашигладаг тул туршилтын бүртгэлээр орно.

## Суулгах

1. VS Code-д энэ төслийн хавтсыг нээнэ. Терминалд `php -v`, `php --ini`, `composer --version`, `mysql --version` ажиллуулж ашиглагдах хувилбар, тохиргоог шалгана.
2. PHP 8.3 буюу түүнээс дээш, Composer 2, MySQL 8 суулгана. PHP-д PDO MySQL, openssl, curl, mbstring, gd, zip, sodium, fileinfo болон XML өргөтгөлүүдийг идэвхжүүлнэ. Windows дээр хүчинтэй CA гэрчилгээний багцыг `curl.cainfo`, `openssl.cafile`-д заана.
3. Windows PowerShell дээр доорх тушаалуудыг төслийн үндсэн хавтсанд ажиллуулна.

```powershell
Copy-Item .env.example .env
composer install
composer check-platform-reqs
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Үүсгэсэн түлхүүрийг `.env` файлын `APP_KEY` талбарт хадгална. Нөөцийг сэргээхэд тухайн үеийн түлхүүр шаардагдах тул тусдаа нууц хадгалах санд хуулна.

4. MySQL админы консолд доорх загварыг ашиглана. Өөрийн урт, давтагдашгүй нууц үгийг оруулна. Суурилуулалтын хэрэглэгчид хүснэгт болон триггер үүсгэх эрх хэрэгтэй. Ажиллуулах эрхийг суулгасны дараа багасгана.

```sql
CREATE DATABASE uc_attendance CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'uc_app'@'localhost' IDENTIFIED BY 'REPLACE_WITH_RANDOM_SECRET';
GRANT ALL ON uc_attendance.* TO 'uc_app'@'localhost';
```

5. `.env` дотор сангийн холболтыг тохируулна. Шинэ, хоосон санд бүтцийг үүсгэнэ. Админ үүсгэхдээ сургуулийн зөвшөөрсөн бодит хаягаа оруулна.

```powershell
php database/install.php
php database/seeders/admin.php admin@example.edu collegeadmin
php -S 127.0.0.1:8080 -t public
```

Терминалд нэг удаа харуулсан нууц үгээр [дотоод портал](http://127.0.0.1:8080) руу нэвтэрнэ. Админ нэвтрээд SMTP, Google, улирал, бүлэг, хичээл болон багшийн хуваарилалтаа тохируулна. Бусад идэвхтэй ажилтан “Нууц үгээ мартсан уу?” холбоосоор и-мэйл баталгаажуулж анхны нууц үгээ үүсгэнэ.

### XAMPP болон VS Code

XAMPP-ийн PHP хувилбар шаардлага хангаж буйг шалгана. VS Code-ийн `php.validate.executablePath`-д өөрийн `php.exe` файлыг заана. Apache virtual host-ийн `DocumentRoot` ба `Directory` хоёрыг төслийн `public` хавтас руу заана. `Options -Indexes` ашиглана. Үндсэн төслийг бүхэлд нь `htdocs`-д бүү байршуул. XAMPP-ийн MariaDB-аас тусдаа MySQL 8 сервер ашиглах бол порт болон хэрэглэгчийг `.env`-д тохируулна.

### Орчны тохиргоо

Бүртгэлийн хүсэлтийн хэсгийг өмнө суулгасан санд нэмэхдээ төслийн хавтсаас MySQL консолд тухайн сангаа сонгоод `SOURCE database/migrations/004_registration_requests.sql` тушаалыг нэг удаа ажиллуулна. Шинэ суулгалтад энэ өөрчлөлтийг суулгагч хийдэг.

Өмнө суулгасан санд хичээлийн хуваарийн 006 migration хийгдсэн бол багшийн хуваарилалтыг идэвхгүй болгох шинэ боломжийг `php database/migrate_assignments.php` командаар нэмнэ. VS Code-ийн дотоод туршилтын санд `./scripts/timetable-local.ps1 assignments` ашиглана. Энэ migration-ийг дахин ажиллуулж болно. Хуваарилалтыг хасах болон өөрчлөхөд өмнөх хичээл, ирцийн түүх хадгалагдана.

| Талбар | Утга |
|---|---|
| APP_NAME | Портал, захидалд ашиглах байгууллагын нэр |
| APP_ENV | Хөгжүүлэлтэд local, туршилтад test, нийтлэхэд production |
| APP_URL | Порталын бүрэн хаяг. Үйлдвэрлэлд HTTPS ашиглана |
| APP_KEY | Нөөц файл шифрлэх 32 байтын base64 түлхүүр |
| APP_DEBUG | Үйлдвэрлэлд false. Веб алдааны дэлгэрэнгүйг хэрэглэгчид харуулахгүй |
| APP_LOCALE | Анхны хэл mn эсвэл en |
| APP_TIMEZONE | Үндсэн цагийн бүс Asia/Ulaanbaatar |
| DB_HOST, DB_PORT | MySQL серверийн хаяг, TCP порт |
| DB_DATABASE | Сургуулийн тусдаа өгөгдлийн сангийн нэр |
| DB_USERNAME, DB_PASSWORD | Зөвхөн энэ санд хандах хэрэглэгч, нууц үг |
| GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET | Google веб клиентийн дугаар ба нууц |
| GOOGLE_REDIRECT_URI | Консолд бүртгэсэн буцах бүрэн хаяг |
| MAIL_HOST, MAIL_PORT | SMTP сервер ба TLS порт. 587 STARTTLS эсвэл 465 SMTPS |
| MAIL_USERNAME, MAIL_PASSWORD | Зөвшөөрөгдсөн SMTP хэрэглэгч ба илгээлтийн нууц |
| MAIL_FROM_ADDRESS, MAIL_FROM_NAME | Баталгаажсан илгээгчийн хаяг ба нэр |
| MYSQLDUMP_PATH | Шаардлагатай бол mysqldump програмын бүтэн зам |

## Google Cloud Console

Google Cloud-д сургуулийн төсөл сонгож Google Auth Platform-ийн Branding, Audience хэсэгт байгууллага, холбоо барих хаяг, туршилтын хэрэглэгчдийг тохируулна. Clients хэсэгт Web application төрлийн OAuth client үүсгэнэ. Authorized redirect URIs-д `https://YOUR-DOMAIN/?p=callback`-г яг ижил хэлбэрээр бүртгэнэ. Дотоод туршилтад `http://127.0.0.1:8080/?p=callback`-г тусад нь нэмнэ. Клиентийн ID, secret, URI-г серверийн орчны тохиргоонд хадгална. [Google OpenID Connect](https://developers.google.com/identity/openid-connect/openid-connect)

Админ **Тохиргоо** хэсгээс Google нэвтрэлтийг асааж, **Хэрэглэгчид** хэсэгт ажилтны хаяг, эрх, идэвхтэй төлөв, Google зөвшөөрлийг хадгална. Ажилтан нууц үгээр нэвтэрч **Миний бүртгэл** дотор нууц үгээ дахин оруулан зөвшөөрсөн Google хаягаа холбоно. Дараагийн удаа Google товчоор нэвтэрнэ. Систем зөвхөн openid, email хүрээ ашиглана.

Имэйл мэдэгдлийн дарааллыг илгээж, тухайн өдрийн дутуу ирцийн сануулга үүсгэхийн тулд серверийн cron эсвэл Windows Task Scheduler-т 5 минут тутам `php database/notifications.php` ажиллуулна. Нууц үг сэргээх захидлыг хүсэлт гаргах үед илгээнэ. Админ шаардлагатай бол Хэрэглэгчид хэсэгт анхны нууц үгийг тохируулж болно.

## Ирц, тайлан ба импорт

Хичээлийн жил → улирал → бүлэг → хичээл → багш → сурагч → хуваарилалт үүсгэнэ. Багш өдөр, цаг, хуваарилалтаа сонгоход тухайн үеийн сурагчдын жагсаалтыг хадгална. Шинэ мөр **Бүртгээгүй** төлөвтэй. Баталгаажсан ирц засахад шалтгаан шаардана. Хоёр хэрэглэгч нэг хувилбарыг засвал дараагийн хадгалалт зөрчлийн мэдэгдэл өгнө.

**Ирцийн хувь** = 100 × (ирсэн + хоцорсон) / (ирсэн + хоцорсон + тасалсан). Чөлөөтэй, өвчтэй, бүртгээгүй мөрийг хуваарьт оруулахгүй. Хуваарь тэг бол “—”. Бүртгэл гүйцэтгэсэн хувь нь бүртгэсэн мөр / нийт мөр. Хичээл тус бүрийн ирц тусдаа тоологдоно. Дутуу тайланд нээсэн бүртгэлийн бөглөөгүй мөрүүд орно.

Импортын хуудаснаас загвар татна. Сурагчийн бүлгийн дугаар нь системийн бүлгийн ID байна. Нэг хуудсанд дээд тал нь 500 мөр оруулж, урьдчилан шалгаад батална. Алдаатай мөрийг засаж файлаа дахин оруулна. Тайлангийн огноо, бүлэг, хичээл ба багшийн шүүлтүүр Excel/PDF-д үйлчилнэ. Нэг PDF-д 2,000, Excel-д 20,000 мөр хүртэл экспортолно.

## Нөөцлөлт ба сэргээх

Админ **Тохиргоо → Нөөцлөлтийн түүх** хэсгээс шифрлэсэн нөөц үүсгэнэ. mysqldump суусан, хувийн `storage/backups` хавтас бичих эрхтэй байх ёстой. Нөөц нь хүснэгтийн өгөгдөл агуулна. Код, migration, logo, тохиргоо болон харгалзах APP_KEY-г тусад нь хадгална. Сэргээхдээ:

1. Тусгаарласан шинэ санд ижил хувилбарын migration-уудаар бүтэц үүсгэнэ. Migration-аар үүссэн суурь мөрүүд давхар орох тул хоосон хүснэгт бүхий бүтцийн хуулбар ашиглана (`mysqldump --no-data`).
2. Хандалт хязгаарласан хавтаст `php database/recover.php backup.ucbak recovered.sql` ажиллуулна. Шифр болон файлын бүрэн бүтэн байдлыг шалгана.
3. Шинэ сангийн MySQL консолд `SOURCE /private/path/recovered.sql` ажиллуулна. Хүснэгт, эрх, ирц болон түүхийг тулгаад дараа нь үйлчилгээг шилжүүлнэ. Хувийн SQL хуулбарыг сургуулийн хадгалалтын журмаар устгана.

## Alwaysdata дээр байрлуулах

1. [Үнийн хуудасны Free багц](https://www.alwaysdata.com/en/offers/) нь хувийн хэрэглээнд зориулагдсан. Эхлээд зохиомол мэдээллээр туршина. Сургуулийн албан хэрэглээг Alwaysdata зөвшөөрч, сургууль өгөгдөл шилжүүлэхийг зөвшөөрсний дараа бодит мэдээлэл ашиглана. [Самбарт](https://admin.alwaysdata.com/) нэвтэрч өөрийн дансанд `universalcollege` байгаа эсэхийг шалгана. Шинээр нээх бол Free (€0), Account name талбарт `universalcollege` сонгоно. Нэр эзэнтэй, бүртгэл хязгаарлагдсан эсвэл төлбөр шаардвал тухайн алхамд зогсоно.
2. **Environment → PHP** хэсэгт PHP 8.4 сонгоно. **Databases → MySQL** дотор MariaDB 10.11 эсвэл 11.4 дээр `universalcollege_irts` нэртэй хоосон сан үүсгэнэ. Самбар нэрийн угтварыг өгсөн бол зөвхөн `irts` гэж бичнэ. Суулгагчид тухайн сангийн Full access (CREATE, ALTER, TRIGGER орно), вебэд тусдаа унших, бичих хэрэглэгч тохируулна. Бодит серверийн хаяг, нэрсийг самбараас тулгана. [MariaDB](https://help.alwaysdata.com/en/docs/web-hosting/databases/mariadb/) · [PHP](https://help.alwaysdata.com/en/docs/web-hosting/languages/php/configuration/)
3. **Remote access → SSH/SFTP** хэсэгт хэрэглэгчээ шалгана. Доорх жишээнд үндсэн хэрэглэгч, 22-р порт ашиглав. Түлхүүрийн хурууны хээг анх холбогдохдоо самбартай тулгана. Нууц үгийг асуух үед нь терминалд оруулна. [SSH заавар](https://help.alwaysdata.com/en/docs/web-hosting/remote-access/ssh/)

   PowerShell дээр бэлдсэн архивыг байршуулна. Дахин байршуулахдаа өмнөх хувилбарыг дарж бичихээс өмнө нөөцөлнө.

   ```powershell
   Set-Location C:\Projects
   sftp universalcollege@ssh-universalcollege.alwaysdata.net
   ```

   SFTP дотор дараах хоёр командыг өгнө.

   ```text
   put universalcollege-alwaysdata.tar.gz
   bye
   ```

   PowerShell руу буцаад `ssh universalcollege@ssh-universalcollege.alwaysdata.net` гэж холбоно. Цаашдын тушаалуудыг SSH терминалд ажиллуулна.

4. Эхний суулгалтад хувийн шинэ хавтас үүсгэнэ. Хавтас байгаа эсвэл аль нэг тушаал алдаа өгвөл зогсож шалтгааныг засна.

   ```sh
   cd ~
   mkdir -m 700 irts
   cd ~/irts
   tar -xzf ~/universalcollege-alwaysdata.tar.gz
   php -v
   composer --version
   composer check-platform-reqs --lock --no-dev
   composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
   composer check-platform-reqs --no-dev
   php tests/check.php
   php tests/backup.php
   command -v mariadb-dump || command -v mysqldump
   ```

   Composer 2 олдохгүй бол [албан заавраар](https://getcomposer.org/download/) хувийн хавтаст суулгаад `composer`-ийн оронд `php ~/composer.phar` ашиглана. PHP CLI болон вебийн хувилбарыг тааруулна. GD, Sodium, PDO MySQL зэрэг шаардлага дутвал **Environment → PHP** дээр шалгаж, шаардлагатай бол хостын тусламжид хандана. Өргөтгөлийн шалгалтыг алгасаж болохгүй.

5. Нууц тохиргоог зөвхөн серверт үүсгэнэ.

   ```sh
   umask 077
   cp -n .env.alwaysdata.example .env
   chmod 600 .env
   php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
   nano .env
   ```

   Шинэ түлхүүрийг `APP_KEY`-д нэг удаа оруулж, хувийн нууцын санд давхар хадгална. `DB_USERNAME`, `DB_PASSWORD`-д суулгах хэрэглэгчийн утгыг хийж, нэр, хост, `MYSQLDUMP_PATH`-ыг тулгана. Нууц үгийг дан хашилтад оруулж хадгална. Nano-д Ctrl+O, Enter, Ctrl+X дарна. `php database/install.php`-г зөвхөн шинэ хоосон санд нэг удаа ажиллуулна. Дараа нь `nano .env`-ээр веб хэрэглэгчийн мэдээлэлд шилжинэ. `php database/seeders/admin.php admin@example.edu collegeadmin`-д өөрийн зөвшөөрөгдсөн хаяг, нэрийг орлуулж анхны админаа үүсгэнэ. Нэг удаа харагдах нууц үгийг хувийн санд хадгална.

6. **Web → Sites** хэсэгт хаяг бүртгэлтэй бол тухайн мөрийг засна. Үгүй бол **Add a site** дарна. Нэрийг **Universal College – Ирцийн бүртгэл**, Address-ийг `universalcollege.alwaysdata.net`, төрлийг **PHP**, Root directory-г `/home/universalcollege/irts/public` гэж өгнө. Самбар `/home/universalcollege/`-ийг харуулсан бол зөвхөн `irts/public` гэж оруулна. PHP 8.4, `display_errors=Off`, `log_errors=On` тохируулж **Redirect HTTP requests to HTTPS**-ийг асаана. [Сайтын тохиргоо](https://help.alwaysdata.com/en/docs/web-hosting/sites/add-a-site/)
7. Гэрчилгээ хүчинтэй болсны дараа [нэвтрэх хуудас](https://universalcollege.alwaysdata.net/?p=login)-ыг утасны дата болон компьютерээс тус тус нээнэ. Доорх HTTPS, эрхийн шалгалтыг хийнэ. Админаар зохиомол бүлэг, сурагч үүсгэж хадгалалт, тайланг шалгана. Бодит сурагчдын сан болон туршилтын SQL файлыг архивт оруулаагүй.

### Alwaysdata дээр нөөцлөх, импортлох

SSH-д нэвтрээд өөрийн сангийн хэрэглэгчийг `DBUSER`-ийн оронд тавина. Нөөц нь нууц мэдээлэл агуулдаг тул хувийн хавтаст хадгалж, SFTP-ээр хамгаалалттай хадгалах сан руу татна.

```sh
umask 077
mkdir -p ~/private-backups
dump=$(command -v mariadb-dump || command -v mysqldump)
file=~/private-backups/irts-$(date +%Y%m%d-%H%M%S).sql
"$dump" -h mysql-universalcollege.alwaysdata.net -u DBUSER -p --single-transaction --triggers --no-tablespaces universalcollege_irts > "$file" && gzip "$file"
```

Сэргээхдээ **Databases → MySQL** дээр `universalcollege_restore` нэртэй шинэ хоосон сан үүсгэнэ. Зөвшөөрөгдсөн нөөцийн нэрээр доорх файлын нэрийг солино. Импортын хэрэглэгч триггер үүсгэх эрхтэй, нөөцийн DEFINER нь уг серверийн зөвшөөрөгдсөн хэрэглэгч байх ёстой. Бүрэн нөөцийн өмнө install.php ажиллуулахгүй.

```sh
set -o pipefail
gzip -dc ~/private-backups/irts-YYYYMMDD-HHMMSS.sql.gz | mysql -h mysql-universalcollege.alwaysdata.net -u DBUSER -p universalcollege_restore
mysql -h mysql-universalcollege.alwaysdata.net -u DBUSER -p universalcollege_restore -e "SELECT COUNT(*) FROM students; SELECT COUNT(*) FROM attendance; SHOW TRIGGERS;"
```

Алдаагүй дуусаж, эх сангийн тоо болон дөрвөн триггер таарсны дараа л шилжүүлэх эсэхээ шийднэ. Аппын шифрлэсэн `.ucbak` файлд доорх тусдаа сэргээх зааврыг ашиглана.

## Интернетэд байршуулах

1. PHP 8.3+ (64 бит), Composer 2, MySQL 8, HTTPS болон PHP CLI дэмждэг хост сонгоно. Домэйны DNS бичлэгийг хост руу зааж, төслийг хувийн хавтаст байрлуулна. Домэйны **DocumentRoot**-ийг уг хавтасны `public/` дэд хавтас руу заана. PHP файлыг сервер ажиллуулдаг, лавлахын жагсаалт хаалттай байх ёстой.
2. Хостын терминалд төслийн үндсэн хавтсаас дараах тушаалуудыг ажиллуулна. `composer.lock`-ийг хамт байршуулна.

   ```sh
   composer install --no-dev --prefer-dist --optimize-autoloader
   composer check-platform-reqs --no-dev
   ```

3. Хостын нууц тохиргоонд эсвэл `public/`-ийн гаднах төслийн үндсэн `.env` файлд утгуудыг өгнө. Шинээр суулгаж байгаа бол `.env.example`-аас хуулж эхэлнэ. `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://танай-домэйн` гэж тохируулна. `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`-д хостын MySQL холболтыг оруулна. PHP ажиллуулдаг хэрэглэгчид нууц файлыг унших эрх өгнө. Шинэ суулгалтын `APP_KEY`-г дээрх PHP тушаалаар үүсгэнэ. Нүүлгэж байгаа бол өмнөх нөөцөө сэргээхэд хэрэгтэй түлхүүрээ хадгална.
4. **Шинэ, хоосон сан** дээр `php database/install.php` ажиллуулаад `php database/seeders/admin.php admin@example.edu collegeadmin` командад өөрийн админы и-мэйл, хэрэглэгчийн нэрийг оруулна. Үүссэн нууц үгийг хувийн нууцын санд хадгална. **Одоо ашиглаж байгаа сайтыг нүүлгэхэд** сангийн бүтэц, триггер, өгөгдлийг нөөцөөс тусдаа санд сэргээж, анги, сурагч, ирцийн тоог эх сантай тулгана. Өмнөх бүртгэлээр нэвтрэх тул суулгагч болон анхны админ үүсгэх алхмыг алгасна. Сургуулийн байршуулсан лого байвал файлыг хамт хуулна.
5. Домэйндээ TLS гэрчилгээ идэвхжүүлж, HTTP хүсэлтийг HTTPS рүү шилжүүлэх дүрмийг хостын удирдлагад тохируулна. TLS-ийг прокси дээр дуусгадаг бол хостын админ PHP-д итгэмжлэгдсэн холболтын `HTTPS=on` төлөв дамжуулна. Үгүй бол production горим 403 буцаана. Google нэвтрэлт ашигладаг бол `GOOGLE_REDIRECT_URI` болон Google Console дахь хаягийг шинэ домэйны `https://танай-домэйн/?p=callback` хаягтай тааруулна.
6. PHP-д `display_errors=Off`, `log_errors=On` тохируулна. PHP процессыг `storage/logs/`, `storage/reports/`, `storage/backups/` болон лого солиход `public/assets/images/` дотор бичих эрхтэй болгоно. Хостын хүсэлтийн логт reset болон callback холбоосын query string хадгалахаас сэргийлнэ. Веб хэрэглэгчийн MySQL эрхийг суулгалтын дараа энэ сангийн өдөр тутмын үйлдлээр хязгаарлана. Нөөцлөх үйлдэл ашиглах бол хост дээр `mysqldump`, `proc_open`, Sodium ажиллаж буйг шалгана.
7. Домэйныг нээж HTTP-ээс HTTPS рүү шилжих, нэвтрэх хуудсан дээрх session cookie нь `Secure`, `HttpOnly`, `SameSite=Lax` байхыг шалгана. Нэвтрээгүй үед `/?p=dashboard` нэвтрэх хуудас руу шилжих ёстой. Туршилтын багшаар өөрийн хичээлийг нээж, менежер болон админаар тус бүрийн цэсийг шалгана. Утас, таблет, компьютер дээр цэсээ нээж, ирцийн хүснэгтээ гүйлгэж үзнэ. Домэйны `/.env` болон `/config/database.php` хаягууд 403 эсвэл 404 буцаах ёстой. Сешний тохиргооны лавлагаа: [PHP гарын авлага](https://www.php.net/manual/en/session.security.ini.php).

## GitHub-аас Alwaysdata руу SSH-ээр байршуулах

**Universal College – Ирцийн бүртгэл** төслийг энэ аргаар байрлуулахад архив хуулах алхмыг алгасна. GitHub Actions туршилт ажиллуулна. Хост дээрх кодыг гараар шинэчилнэ.

### 1. GitHub дээр хувийн сан үүсгэх

[New repository](https://github.com/new) нээгээд Owner-ийг сонгоно. Нэрийг `universalcollege`, харагдах байдлыг **Private** болгоно. README, .gitignore, лиценз нэмэх сонголтыг унтрааж **Create repository** дарна. Нэр давхардвал тухайн санг шалгаж, өөр нэрээр үргэлжлүүлэхгүй. Доорх `OWNER` бүрийг GitHub дээр сонгосон эзэмшигчийн нэрээр солино.

### 2. VS Code-ийн PowerShell дээр анхны хувилбарыг илгээх

```powershell
Set-Location C:\Projects\irts-program
git status --short --branch
git remote
git add -- .gitignore .env.example .env.alwaysdata.example .github/workflows/test.yml .vscode/tasks.json README.md README.en.md composer.json composer.lock app config database lang public routes scripts storage tests
git diff --cached --name-only
git diff --cached --check
```

Нууц утга, бодит сурагчдын файл, нөөц орсон бол зогсоно. Орчны хоёр загварт нууц талбарууд хоосон, SQL файлуудад зөвхөн migration болон зохиомол тестийн өгөгдөл байх ёстой. Анхны commit-оос өмнө андуурч нэмсэн файлыг `git rm --cached -- ФАЙЛ` гэж жагсаалтаас хасна. `main` салбарт, `origin` тохируулаагүй үед дараахыг ажиллуулна.

```powershell
git commit -m "Universal College attendance portal"
git remote add origin https://github.com/OWNER/universalcollege.git
git push -u origin main
```

Хөтчөөр GitHub-д нэвтэрнэ. GitHub дээр **Private**, **main**, **Actions → Attendance tests**-ийн дүнг шалгана.

### 3. Хостод зөвхөн унших эрх өгөх

Дээрх Alwaysdata зааврын 1–3 дахь алхмаар Free багц, PHP, MySQL, SSH эрхээ шалгана. PowerShell дээр `ssh universalcollege@ssh-universalcollege.alwaysdata.net` гэж нэвтэрнэ. **Хостын SSH терминалд** дараахыг ажиллуулна. Ижил нэртэй түлхүүр байвал дарж бичихгүй.

```sh
mkdir -p ~/.ssh
chmod 700 ~/.ssh
ssh-keygen -t ed25519 -f ~/.ssh/universalcollege_github -C "universalcollege read-only"
cat ~/.ssh/universalcollege_github.pub
```

Зөвхөн `.pub` мөрийг GitHub → universalcollege → **Settings → Deploy keys → Add deploy key** хэсэгт оруулна. Title нь `Alwaysdata universalcollege`. **Allow write access**-ийг унтраалттай үлдээнэ. [GitHub-ийн заавар](https://docs.github.com/en/authentication/connecting-to-github-with-ssh/managing-deploy-keys)

`nano ~/.ssh/config` нээж дараах хэсгийг нэг удаа ерөнхий `Host *` дүрмийн өмнө оруулна. Ctrl+O, Enter, Ctrl+X дарна.

```text
Host github-universalcollege
    HostName github.com
    User git
    IdentityFile ~/.ssh/universalcollege_github
    IdentitiesOnly yes
```

Анхны холболтод [GitHub-ийн SSH хурууны хээ](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/githubs-ssh-key-fingerprints)-г тулгана. `ls-remote` нь main салбарын дугаарыг харуулах ёстой. `~/irts` дотор өмнөх сайт байвал давхар clone хийхээс өмнө нөөцөлж, тусдаа шинэ хавтас ашиглана.

```sh
chmod 600 ~/.ssh/config
git ls-remote github-universalcollege:OWNER/universalcollege.git refs/heads/main
git clone --branch main --single-branch github-universalcollege:OWNER/universalcollege.git ~/irts
cd ~/irts
git config pull.ff only
git status --short --branch
```

### 4. PHP, сан, HTTPS тохируулах

Дээрх **Alwaysdata дээр байрлуулах** хэсгийн 4 дэх алхмыг `php -v` мөрөөс үргэлжлүүлж 5–7-г хийнэ. Серверийн нууц утгуудыг `~/irts/.env` дотор хадгална. Ашиглаж буй сантай бол install.php болон анхны админ үүсгэх алхмыг алгасна. Зөвхөн `/home/universalcollege/irts/public`-ийг Web → Sites дотор нээнэ. Төслийн үндсэн хавтас руу заасан давхар сайт байж болохгүй. HTTPS шилжилтийг SSH дээр шалгана.

```sh
curl -I http://universalcollege.alwaysdata.net/
curl -I 'https://universalcollege.alwaysdata.net/?p=login'
curl -I 'https://universalcollege.alwaysdata.net/?p=dashboard'
```

Эхний хариу HTTPS рүү шилжиж, хоёр дахь нь 200 болон Strict-Transport-Security, гурав дахь нь нэвтрэх хуудас руу 303 буцаана. Доорх хамгаалалтын шалгалтыг давхар хийнэ.

### 5. Дараагийн шинэчлэлт

Компьютер дээр `git status`, `git add -- ФАЙЛ`, `git diff --cached`, `git commit -m "Засварын тайлбар"`, `git push` дарааллаар өөрчилсөн файлаа илгээнэ. Туршилт тэнцсэний дараа хостын сангаа нөөцөлж SSH дээр шалгана.

```sh
cd ~/irts
git status --short
git rev-parse HEAD
git fetch origin main
git diff --name-status HEAD origin/main
```

Өмнөх commit-ийн дугаарыг хадгална. Хост дээр өөрчлөлт байвал эхлээд тулгана. Шинэ migration байвал нөөцөөс сэргээсэн тусдаа санд туршиж, тухайн хувилбарын зааврыг дагана. Ердийн кодын шинэчлэлд дараахыг ажиллуулна.

```sh
git pull --ff-only origin main &&
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction &&
composer check-platform-reqs --no-dev &&
php tests/check.php &&
php tests/backup.php
```

Дараа нь нэвтрэлт, эрх, тайланг шалгана. Серверийн `.env`, байршуулсан лого, нөөц, суулгагчийн үүсгэсэн sitemap нь Git-ээс тусдаа хадгалагдана.

Домэйн баталгаажсаны дараа Search Console-д DNS TXT ашиглан эрхээ баталж, нийтийн `/sitemap.xml`-г илгээнэ. Суулгагч APP_URL-аар нүүр хуудасны sitemap бичдэг. Домэйн солигдвол түүнийг шинэчилнэ. Нэвтрэх, тайлан болон хувийн хуудсууд noindex толгойтой. Индексжүүлэх эсэхийг хайлтын систем шийднэ.

## Туршилт

`composer test` нь хэл, харагдац, огноо, ирцийн тооцоог шалгана. Интеграцийн туршилтад шинээр үүсгэсэн `attendance_test` сан, `APP_ENV=test`, SMTP идэвхгүй орчин хэрэглэнэ. Суулгагч ажиллуулсны дараа MySQL консолд `SOURCE tests/fixtures.sql`, дараа нь терминалд `php tests/integration.php` ажиллуулна. Туршилтын өгөгдөл нь зохиомол. Google баталгаажуулалт, бодит и-мэйл хүргэлт, TLS болон нөөц сэргээх ажиллагааг сургуулийн туршилтын орчинд тусад нь баталгаажуулна.

