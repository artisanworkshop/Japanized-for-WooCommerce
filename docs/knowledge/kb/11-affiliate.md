---
type: kb
slug: jp4wc-affiliate
title: A8.net・felmat の成果を計測する
category: jp4wc-affiliate
order: 10
products: [1848]
source: readme.txt (Additional Features), src/js/jp4wc/admin/settings/components/AffiliateSettings.js, includes/class-jp4wc-affiliate.php
---

日本のアフィリエイトサービスの A8.net と felmat（フェルマ）の計測用のタグを、ストアに入れます。広告から来たお客様の注文が、それぞれのサービスで成果として計測されます。

ストアの通貨が日本円のときだけ動きます。

## A8.net

1. 「WooCommerce > JP4WC 設定」の「アフィリエイト」タブを開きます。
2. 「A8.net 設定」の「A8.net を有効にする」を ON にします。
3. 「A8.net PID」に、A8.net で発行されたプログラム ID を入力して、「設定を保存」をクリックします。

![「アフィリエイト」タブの「A8.net 設定」。「A8.net を有効にする」が ON](https://wc4jp-pro.work/wp-content/uploads/2026/12/jp4wc-affiliate-a8.png)

「テストモード」を ON にすると、入力した PID の代わりにテスト用の PID で計測します。A8.net の導入の確認で使い、確認が終わったら OFF にしてください。

## felmat

1. 「アフィリエイト」タブの「felmat 設定」の「felmat (フェルマ)を有効にする」を ON にします。
2. 「felmat (フェルマ) PID」に、felmat で発行された ID を入力して、「設定を保存」をクリックします。

## 入るタグ

有効にしたサービスの計測用のスクリプトを、サイトのすべてのページに入れます。注文完了のページには、成果を知らせるタグを入れ、注文番号と、注文の商品と金額をそのサービスに送ります。

サイトのプライバシーポリシーに、アフィリエイトサービスへ送る情報を書いておいてください。
