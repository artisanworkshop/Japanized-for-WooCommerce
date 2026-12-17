---
type: kb
slug: jp4wc-paidy
title: Paidy（あと払い）を申し込む・設定する
category: jp4wc-payment
order: 30
products: [1848]
source: readme.txt (Payment Methods, Recommendations, External Services, Changelog 3.3.0, 3.5.0), src/js/jp4wc/admin/settings/components/PaidyCard.js, includes/gateways/paidy/class-wc-gateway-paidy.php, includes/gateways/paidy/class-wc-paidy-admin-wizard.php, includes/gateways/paidy/class-wc-paidy-apply-receiver.php, src/js/paidy/main-hooks/on-boarding-settings.js, src/js/paidy/admin/onboarding-step/index.js
---

Paidy は、お客様がメールアドレスと携帯電話番号だけで、お買い物の代金を翌月にまとめて支払える決済方法です。このプラグインから Paidy に申し込み、決済方法として設定できます。Paidy の決済は、単体のプラグインとしても提供されています。

## 申し込む

ストアが Paidy をまだ使っていなければ、「WooCommerce > JP4WC 設定」の「支払方法設定」タブの上に「Paidy のあと払いを導入できます」のカードが出ます。「Paidy を申し込む」をクリックすると、申し込みの画面（Paidy オンボーディング）が開きます。最初にインストールしたときにも、一度だけ自動で開きます。

申し込みの内容は、職人工房が運営する paidy.artws.info を通して Paidy に届きます。送るのは、サイトの名前と URL、連絡先（メールアドレス・電話番号）、代表者の氏名と生年月日、審査のアンケートの回答と、サイトを確かめるためのハッシュです。

申し込みを送信できなかったときは、入力した内容のまま申し込みの画面に残り、エラーが表示されます。時間をおいて、もう一度送信してください。送信できたときは、審査中の画面に申し込みIDが表示されます。

## API キーを入力する

審査の結果と API キーは、今はサイトに自動では届きません（バージョン 3.5.0 から）。審査に通ったら、Paidy から受け取った API キーを、Paidy の設定画面に入力します。申し込みの画面は、審査が終わっても「ステータス: 審査中です」のままです。

申し込んだ後は、「WooCommerce > 設定 > 決済 > あと払い（ペイディ）」を開いても、申し込みの状態だけが出て、API キーの欄は出ません。次の手順で入力します。

1. 管理画面のアドレス（`https://<サイトのドメイン>/wp-admin/`）の後ろに `admin.php?page=wc-settings&tab=checkout&section=paidy&wizard=false` を付けて開きます。Paidy の設定画面が、入力欄のある形で開きます。
2. 「API 公開鍵」「API シークレットキー」と、ほかの項目（下の「決済の設定」）を入力して保存します。

API キーを保存した後は、「WooCommerce > 設定 > 決済 > あと払い（ペイディ）」から、いつもこの入力欄のある画面が開きます。

## カードを出さないようにする

カードは、Paidy が有効でなく、ストアの通貨が日本円で、まだ申し込んでおらず、Paygent 経由で Paidy を使っていないときに出ます。

- 「あとで」: しばらく出さなくなります。180 日以上たった後のアップデートで、最近 30 日に支払い済みの注文があれば、もう一度だけ出ます。
- 「今後表示しない」: もう出しません。

「一般設定」タブの「おすすめを表示しない」では、このカードは止まりません。

## 決済の設定

「WooCommerce > 設定 > 決済 > あと払い（ペイディ）」で設定します。

| 設定 | 内容 |
|---|---|
| 有効／無効 | 「Paidy 決済を有効にする」で、購入手続きに出します |
| タイトル・説明 | 購入手続きで、お客様に見せる名前と説明 |
| 環境 | 「ライブ」（本番の決済）か「サンドボックス」（テスト） |
| API 公開鍵・API シークレットキー | Paidy の管理画面で確認できる本番用のキー。テスト用のキーは別の欄に入れます |
| 店舗名・ロゴイメージ | Paidy の決済画面に出す店舗名とロゴ（ロゴは任意。168×168 推奨） |
| 通知メール | Paidy との接続でエラーが起きたときに、メールで知らせる先 |
| Webhook について | Paidy の管理画面に設定する Webhook の URL |

## 注文の状態と Paidy の決済

| 注文の操作 | Paidy の決済 |
|---|---|
| 注文を「完了」にする | 売上を確定します |
| 「処理中」の注文を「キャンセル済み」にする | 決済を取り消します |
| 「完了」の注文を「キャンセル済み」にする | Paidy で返金します |
| 注文の編集画面で返金する | その金額を Paidy で返金します |

Paidy の処理がエラーになったときは、注文のメモに残ります。Paidy の管理画面で状態を確かめてください。
