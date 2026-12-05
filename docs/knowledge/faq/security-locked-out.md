---
type: faq
slug: jp4wc-login-locked-out
title: ログイン試行回数の制限で、自分がログインできなくなりました
category: jp4wc-security
order: 40
products: [1848]
source: src/js/jp4wc/admin/settings/components/SecuritySettings.js
---

「ロック時間（分）」がたてば、またログインできます。すぐにログインしたいときは、`wp-config.php` に `define( 'JP4WC_LOGIN_LIMIT_DISABLE', true );` を加えると、制限が止まります。ログインできたら、その行を消してください。

詳しくは[ログイン試行回数を制限する](/kb/jp4wc-login-limit/)をご覧ください。
