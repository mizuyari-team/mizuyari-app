<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

### 植物のCSV取り込み
- `/plants/import` から、UTF-8のCSV（最大500行、2MB）をアップロードする
- 見出し行：`name,species,location,pot_size,daily_base_ml,default_interval_days`
- 1行でも不正なら、全件取り消し（行番号付きでエラー表示）
- 同じ名前の植物は登録できない（水やり記録のCSVで、植物名から記録先を特定するため）。同じ種類を複数育てる場合は、「バジル①」「バジル②」のように区別できる名前を付ける

## バックアップと復元

データは、`.env.example` のとおり SQLite（`database/database.sqlite`）に入っている。

- 取得：`mkdir -p backups` のあと、`sqlite3 database/database.sqlite ".backup backups/db-$(date +%Y%m%d-%H%M).sqlite"`（アプリを動かしたままでも取れる）
- 復元：`sail down` してから、`cp backups/db-日時.sqlite database/database.sqlite`、そのあと `sail up -d`（現在のデータを上書きするので、先に新しいバックアップを取る）
- 写真はDBではなく `storage/app` 以下にあるため、別に固める：`tar czf backups/photos-日時.tar.gz -C storage/app private`
- `backups/` は `.gitignore` 済み。個人情報やパスワードのハッシュを含むため、GitHubに上げない（`database/database.sqlite` も `database/.gitignore` で除外済み）
- サンプルデータの状態に戻すだけなら、`sail artisan migrate:fresh --seed` で足りる
- `.env` を `DB_CONNECTION=mysql` に変えている場合は、DBの中身が MySQL コンテナ側にある。その場合の取得は `sail exec mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > backups/backup-日時.sql`、復元は `sail exec -T mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < backups/backup-日時.sql`

## 写真の表示

写真は非公開で保存し、画面からは認可つきのURLで配信する。環境構築のあとに `sail artisan storage:link` を実行しておく（旧データの写真が `public` ディスクにある場合の表示に必要）。
