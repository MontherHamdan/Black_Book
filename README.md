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

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains over 2000 video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the Laravel [Patreon page](https://patreon.com/taylorotwell).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Cubet Techno Labs](https://cubettech.com)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[Many](https://www.many.co.uk)**
- **[Webdock, Fast VPS Hosting](https://www.webdock.io/en)**
- **[DevSquad](https://devsquad.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel/)**
- **[OP.GG](https://op.gg)**
- **[WebReinvent](https://webreinvent.com/?utm_source=laravel&utm_medium=github&utm_campaign=patreon-sponsors)**
- **[Lendio](https://lendio.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
# Black_Book

## Customer accounts deployment

Deploy the Laravel changes and the `new-blackbook` React frontend together. The React
build must use `VITE_APP_API_URL=https://<backend-host>/api/v1`; the old Vue directory
inside this repository is not the customer account frontend.

1. Run `php artisan migrate --force` before enabling the new checkout.
2. Run `php artisan optimize:clear` and rebuild the deployment's configuration,
   route and view caches. Deploy `public/js/invoice-download.js` and
   `public/assets/libs/invoice/` alongside the PHP code.
3. Build the React checkout with `npm run build` in the `new-blackbook` repository
   and publish its `dist` directory. Configure SPA fallback for `/account` and
   `/account/orders/*` just like `/product`.
4. Preview historical linking with `php artisan customers:link-orders`.
   To apply the reviewed links, run `php artisan customers:link-orders --apply`.
   Invalid phones are skipped. Existing customer passwords are never reset.

Customers are created on successful checkout. The initial password is their
normalized Jordanian phone number (`07xxxxxxxx`), stored as a hash. Customers
can change it from `/account`; subsequent unauthenticated orders for that phone
require the current password. Active customer sessions can place orders for a
different recipient. Changing the password revokes other sessions. Customer
identity is separate from staff accounts; no SMS provider is required.

Checkout accepts `submission_key` (UUID) to make retries idempotent per customer.
Customer APIs live under `/api/v1/customer`. Invoice URLs are obtained from the
customer's authenticated order endpoint and expire after ten minutes. Old unsigned
public invoice URLs no longer grant access. PDF/PNG generation runs in the invoice
page using bundled libraries; the prepared file has explicit save/share controls.

Validation: `php artisan test --filter=CustomerAccountTest` and
`node --test tests/JavaScript/invoice-download.test.cjs`. The React project also
supports `node --test src/lib/*.test.js` and `npm run build`.

## Group discount plans

Each plan in **Plans** covers one range of active orders on a group code: `min_orders`, inclusive `max_orders` (empty = "and more") and `discount_price`, a fixed JOD discount per order. Ranges of different plans must not overlap; a count outside every range gets no discount. Example ladder: 2 → 1 JD, 3–10 → 3 JD, 11+ → 5 JD.

A group code still selects a plan, but only to show it to the customer. Its discount always comes from the plan whose range contains the code's current count of non-deleted, non-canceled orders (repeat orders by the same customer count). Until at least one plan has a range, group codes keep their own plan's flat discount and do not reprice (the behaviour before ranges).

Open group orders are repriced transactionally from their saved `final_price`, never from current catalog prices. Joining, cancellation, deletion, restoration, order edits, and creating, editing or deleting a plan update every open group. Coupon checking quotes the prospective count including the joining order; checkout revalidates it under the code lock. Stale quotes and stale admin reviews must be reviewed again.

In **Discount Codes → Review group**, an admin or supervisor reviews member totals and permanently closes the code. Closing snapshots the count and discount, disables customer edits, and prevents new orders using that code. Shipments require a closed group. Subsequent cancellations do not reprice remaining orders. There is no reopening or automatic payment refund/collection; close the group before collecting payment. A new group requires a new code.

Deploy backend first and run `php artisan migrate --force`, then `php artisan view:cache` and `php artisan queue:restart` (the main deployment workflow runs these). Migration `2026_12_05_090000_give_each_group_plan_its_own_range.php` adds the range columns without giving existing plans a range, and stores the current discount of every closed group in `locked_discount` so closed groups never change. Right after deploying, edit each plan in **Plans → Edit** to set its range and discount, before issuing new group codes; while you add them one by one, open groups reprice at each save. Then deploy the frontend; it also reads the older per-plan `tiers` responses, so either order works.

Focused validation: `php artisan test --compact --filter='GroupPricingTiersTest|OrderDiscountPricingTest|CustomerOrderEditingTest|CustomerAccountTest'`.
