---
type: faq
slug: jp4wc-wpml
title: 多言語サイト（WPML）で使えますか？
category: jp4wc-address
order: 30
products: [1848]
source: readme.txt FAQ "Is the plugin compatible with multilingual sites?", includes/class-jp4wc-address-fields.php
---

WPML が有効なときは、このプラグインが WooCommerce の住所の入力欄と住所の表示に加えるものを、すべて WPML の今の言語が日本語のときだけ使います（WPML の `ICL_LANGUAGE_CODE` 定数を読んでいます）。読み仮名の欄、「送付先電話番号」の欄、「会社名」の設定、敬称（様）、日本の住所の表示順がこれに当たり、クラシックのチェックアウト、マイアカウント、注文の住所で効きます。

Checkout Block の読み仮名の欄、配達希望日・配達時間帯、決済方法などのほかの機能は、言語にかかわらず同じように動きます。

WPML のほかに、言語の設定は見ていません。WPML の無いサイトでは、サイトの言語にかかわらず使います。
