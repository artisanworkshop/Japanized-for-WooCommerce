---
type: faq
slug: jp4wc-security-what-is-sent
title: セキュリティチェックは、どこに何を送りますか？
category: jp4wc-security
order: 10
products: [1848]
source: readme.txt (External Services "Artisan Workshop vulnerability feed")
---

1 日 1 回、wc.artws.info（職人工房）から既知の脆弱性の一覧を取得します。そのリクエストで送るのは、User-Agent ヘッダーに入った、このプラグイン・WordPress・WooCommerce・PHP のバージョンだけです（どのリクエストとも同じく、サーバーの IP アドレスは相手に分かります）。

サイトの URL、インストールしているプラグインとテーマの一覧、チェックの結果は送りません。照らし合わせとほかのチェックは、サイトの中で行います。これらを送るのは、同意したうえで使う[無料セキュリティ診断](/kb/jp4wc-free-security-check/)だけです。
