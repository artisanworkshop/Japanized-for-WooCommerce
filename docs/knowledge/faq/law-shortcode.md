---
type: faq
slug: jp4wc-law-shortcode
title: 特定商取引法に基づく表記を、ページに表示するには？
category: jp4wc-law
order: 5
products: [1848]
source: readme.txt (Frequently Asked Questions), src/js/jp4wc/admin/settings/components/LawSettings.js, includes/class-jp4wc-shortcodes.php
---

「WooCommerce > JP4WC 設定」の「特定商取引法」タブで項目を入力して保存し、固定ページの本文にショートコード `[jp4wc_law]` を入れて公開します。ブロックエディターでは、「ショートコード」ブロックに入れます。ショートコードはタブの先頭にも出ていて、「ショートコードをコピー」ボタンでコピーできます（バージョン 3.5.0 から）。

ページには、入力した項目が表で表示されます。空の項目は表に出さず、項目が1つも入力されていないときは、お客様には何も表示しません。WooCommerce を管理できるユーザーには、入力されていない必須の項目が表の上に出ます。

欄で改行すると、表でもその位置で改行されます。リンク（`a`）、改行（`br`）、太字（`strong`・`b`）は HTML でも書けます。
