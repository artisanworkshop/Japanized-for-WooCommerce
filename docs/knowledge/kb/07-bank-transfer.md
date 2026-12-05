---
type: kb
slug: jp4wc-bank-transfer
title: 銀行振込・郵便振替・店頭支払いを使う
category: jp4wc-payment
order: 10
products: [1848]
source: readme.txt (Payment Methods), src/js/jp4wc/admin/settings/components/PaymentSettings.js, includes/gateways/bank-jp/class-wc-gateway-bank-jp.php, includes/gateways/postofficebank/class-wc-gateway-postofficebank-jp.php, includes/gateways/atstore/class-wc-gateway-atstore-jp.php
---

日本の銀行口座への振込、ゆうちょ銀行の郵便振替、お店での支払いを、WooCommerce の決済方法として加えます。どれも、お客様が後から支払う決済方法です。

## 決済方法を加える

1. 「WooCommerce > JP4WC 設定」の「支払方法設定」タブを開きます。
2. 「支払い方法」で、使う決済方法を ON にして、「設定を保存」をクリックします。

![「支払方法設定」タブの「支払い方法」。「銀行振込 (日本国内向け)」が ON](https://wc4jp-pro.work/wp-content/uploads/2026/12/jp4wc-payment-methods.png)

| 決済方法 | ON にする設定 |
|---|---|
| 銀行振込 (日本国内向け) | 「銀行振込の支払い方法を有効にする」 |
| 郵便振替 | 「郵便振替による支払い方法を有効にする」 |
| 店頭支払い | 「店頭支払い方法を有効にする」 |

ON にすると、WooCommerce の「設定 > 決済」の一覧に、その決済方法が加わります。購入手続きに出すには、次に WooCommerce の決済の設定で有効にします。

## 決済の設定で有効にする

「WooCommerce > 設定 > 決済」で、加えた決済方法の設定を開き、有効にします。どの決済方法も、次の項目を設定できます。

| 設定 | 内容 |
|---|---|
| タイトル | 購入手続きで、お客様に見せる決済方法の名前 |
| 説明 | 購入手続きで、決済方法の下に出す説明 |
| 指示 | 注文完了のページとメールに加える案内 |

### 振込先の口座（銀行振込・郵便振替）

銀行振込は「振込銀行口座詳細」に、「銀行名」「支店名」「口座種別」「口座番号」「口座名義」を入力します。郵便振替は「ゆうちょ口座詳細」に、「記号」「口座番号」「口座名義」を入力します。「口座を追加」で複数の口座を登録できます。

振込先の口座は、注文完了のページと、お客様への注文のメールに出ます。メールでの位置は「振替口座表示位置」（9 は注文の詳細の前、15 は後）で、指示と口座の順番は「指示と振替口座の表示順序」で変えられます。

## 注文を受けた後

この 3 つの決済方法の注文は、「保留中」で届き、在庫が減ります。入金を確かめたら、注文を「処理中」（発送の準備に入る状態）に変えてください。

店頭支払いで合計が 0 円の注文は、支払い済みとして扱います。
