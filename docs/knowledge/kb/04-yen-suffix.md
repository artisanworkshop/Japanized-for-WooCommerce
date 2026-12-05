---
type: kb
slug: jp4wc-yen-suffix
title: 金額を「1,000円」の形で表示する
category: jp4wc-price-display
order: 10
products: [1848]
source: readme.txt (Price Display, FAQ "How do I show prices as "1,000円" instead of "¥1,000"?", Changelog 3.3.0), src/js/jp4wc/admin/settings/components/GeneralSettings.js
---

日本円の金額を、「¥1,000」ではなく「1,000円」の形で表示します。WooCommerce が金額を出すところ（ストアの商品とカート、Cart と Checkout のブロック、メール、管理画面）すべてで変わります。初期設定は OFF です。

## 有効にする

1. 「WooCommerce > JP4WC 設定」の「一般設定」タブを開きます。
2. 「金額の表示設定」の「日本円の金額を「1,000円」の形で表示する」を ON にします。
3. 「設定を保存」をクリックします。

![「金額の表示設定」の「日本円の金額を「1,000円」の形で表示する」が ON](https://wc4jp-pro.work/wp-content/uploads/2026/12/jp4wc-yen-suffix.png)

ストアの通貨が日本円でないときは、設定の下にお知らせが出ます。この設定で変わるのは、日本円の金額だけです。

## WooCommerce の「通貨記号の位置」との関係

ON のあいだは、日本円の金額に WooCommerce の一般設定の「通貨記号の位置」を使いません。ストアの通貨が日本円のあいだは、その設定を変えられなくなります。

「通貨記号の位置」の保存されている値はそのまま残ります。この設定を OFF にすると、保存されている位置に戻ります。

## 記号を変える（開発者向け）

「円」の代わりに別の文字を使うときは、`jp4wc_yen_suffix_symbol` フィルターで変えられます。
