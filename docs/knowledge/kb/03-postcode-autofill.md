---
type: kb
slug: jp4wc-postcode-autofill
title: 郵便番号から住所を入力する（クラシックのチェックアウト）
category: jp4wc-address
order: 20
products: [1848]
source: readme.txt (Address & Name Management, External Services, FAQ "How do I enable the postal code auto-fill feature?"), src/js/jp4wc/admin/settings/components/GeneralSettings.js, includes/class-jp4wc-address-yahoo-auto-entry.php, includes/class-jp4wc-yahoo-api-endpoint.php
---

お客様が郵便番号を入力すると、Yahoo! JAPAN の住所検索の API で住所を調べ、都道府県・市区町村・番地の欄に入れます。クラシックのチェックアウト（ショートコードで作った購入手続きのページ）の請求先と配送先、マイアカウントの住所の編集で使えます。

## 有効にする

1. Yahoo! JAPAN の開発者向けのサイト（Yahoo!デベロッパーネットワーク）で、アプリケーション ID を取得します（無料）。
2. 「WooCommerce > JP4WC 設定」の「一般設定」タブを開きます。
3. 「顧客入力項目設定」の「クラシックチェックアウトのみ」の下の「郵便番号自動住所入力」を ON にします。
4. 出てきた「Yahoo! APP ID」に、取得したアプリケーション ID を入力し、「設定を保存」をクリックします。

![「顧客入力項目設定」の「郵便番号自動住所入力」を ON にすると出る「Yahoo! APP ID」の欄](https://wc4jp-pro.work/wp-content/uploads/2026/12/jp4wc-postcode-autofill.png)

試しに少し使うだけなら、「Yahoo! APP ID」は空のままでも動きます。そのときは、プラグインに入っている共用の ID を使います。ストアで使うときは、ご自分のアプリケーション ID を入力してください。

## 送るもの

お客様が入力した郵便番号を、Yahoo! JAPAN の住所検索の API に送ります。この機能を使うたびに送ります。Yahoo! JAPAN の利用規約とプライバシーポリシーは、Yahoo! JAPAN のサイトでご確認ください。

## Checkout Block で使うとき

この機能はクラシックのチェックアウト用です。Checkout Block（ブロックで作った購入手続きのページ）での郵便番号からの住所入力は、有料のアドオン [Japanized for WooCommerce PRO](https://wc4jp-pro.work/product/jp4wc-pro/) の機能です。PRO では Google Maps Geocoding API のキーを使います。設定は [Checkout Block の住所自動入力を設定する](/kb/jp4wc-pro-postcode-autofill/)をご覧ください。

「一般設定」タブの「日本非対応住所」が ON のあいだは、この機能は働きません。
