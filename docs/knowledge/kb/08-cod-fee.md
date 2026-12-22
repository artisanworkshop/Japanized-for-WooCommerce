---
type: kb
slug: jp4wc-cod-fee
title: 代金引換の手数料を設定する
category: jp4wc-payment
order: 20
products: [1848]
source: readme.txt (Payment Methods), src/js/jp4wc/admin/settings/components/PaymentSettings.js, includes/class-jp4wc-cod-fee.php, includes/gateways/cod/class-wc-gateway-cod2.php, includes/gateways/cod/class-wc-addons-gateway-cod2.php
---

代金引換の注文に、手数料を加えます。WooCommerce 標準の「代金引換」に使えるほか、WooCommerce Subscriptions の定期購入に対応した「定期購入対応代金引換」を加えられます。

## WooCommerce 標準の代金引換の手数料

1. 「WooCommerce > 設定 > 決済」で、「代金引換」を有効にします。
2. 「WooCommerce > JP4WC 設定」の「支払方法設定」タブを開きます。
3. 「代引き手数料設定」の項目を入力して、「設定を保存」をクリックします。

![「代引き手数料設定」の入力欄](https://wc4jp-pro.work/wp-content/uploads/2026/12/jp4wc-cod-fee.png)

| 設定 | 内容 |
|---|---|
| 手数料表記名 | カート・購入手続き・注文に出す手数料の名前 |
| 手数料金額 | 代金引換の注文に加える手数料 |
| 手数料無料設定金額 | 商品の小計がこの金額を超える注文では、手数料をかけません。空欄か 0 なら、いつも手数料をかけます |
| 手数料の消費税処理 | 「非課税」「税込」（手数料に消費税を含む）「税抜き」（手数料に消費税を加える）から選びます |
| 税区分 | 手数料にかける税率の区分。「スタンダード」（標準税率）と、「WooCommerce > 設定 > 税」の「追加の税金クラス」にある区分（日本語でインストールしたサイトでは「軽減税」「免税」など）から選びます |

手数料は、お客様が購入手続きで代金引換を選んだときに、合計に加わります。

## 定期購入対応代金引換

WooCommerce Subscriptions の定期購入の注文でも、代金引換を使えるようにする決済方法です。

1. 「支払方法設定」タブの「支払い方法」で、「定期購入対応代金引換」の「定期購入注文で代金引換を有効にする」を ON にして保存します。
2. 「WooCommerce > 設定 > 決済 > 定期購入対応代金引換」で有効にします。

定期購入対応代金引換の手数料は、「支払方法設定」タブではなく、この決済方法の設定画面の「定期購入対応代金引換の手数料設定」で設定します。

この設定画面の「税区分」には「不要」もあります。「不要」を選ぶと、手数料に消費税はかかりません（バージョン 3.5.1 から。3.5.0 までは標準税率がかかっていました）。「支払方法設定」タブの「税区分」に「不要」が出るのは、標準の代金引換の税区分として「不要」が保存されている店舗だけです。標準の代金引換で手数料に消費税をかけないときは、「手数料の消費税処理」で「非課税」を選んでください。

## 金額に応じて手数料を変えるとき

注文の金額に応じて手数料を段階的に変えるのは、有料のアドオン [Japanized for WooCommerce PRO](https://wc4jp-pro.work/product/jp4wc-pro/) の機能です。運送会社の代引手数料の表のような計算もできます。設定は [代引き複数手数料を設定する](/kb/jp4wc-pro-cod-fees/)をご覧ください。
