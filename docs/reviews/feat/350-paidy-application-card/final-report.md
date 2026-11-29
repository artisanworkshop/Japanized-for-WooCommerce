# dev-cycle 最終報告: feat/350-paidy-application-card

## 開発内容
- タスク: #350 [販促表示の刷新] T3 Paidy 申し込みの導線を、初回だけの転送と決済タブのカードに変える（3.3.0、エピック #347）
- PR: #357 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/357
- 承認された計画の要約:
  - `paidy_do_activation_redirect` を立てるのは初回インストールだけ。更新では残っていたフラグを消す。有効化フックを削除し、無効化でも立てない
  - `paidy_redirect_to_wizard()` は、店舗管理者が開く GET の管理画面での最初の判定でフラグを消す（条件に合わなくても消す）
  - 決済タブに「Paidy を申し込む」カードを置く（`JP4WC_Paidy_Card`、サイト全体の状態、REST 2 本、180 日後の更新で注文があれば 1 回だけ再表示）
  - 全ページに出ていた `paidy_pr` の通知を削除する
- コミット:
  - a279ab7 feat: open the Paidy wizard only after the first install
  - 530f533 feat: suggest Paidy on the Payment tab instead of every admin page
  - 24e8699 test: cover the Apply for Paidy card in E2E
  - 5c41c59 fix: decide the Paidy wizard redirect on a GET request only（R1-1）
  - d3f3bd5 fix: read the Paidy card state again before showing it after an update（R1-2）
  - 6320ba7 test: wait for the card's answer before checking it is not shown（R1-3）
  - ba7f34f docs: record the review loop of the Paidy application card
  - ee2ccdf fix: move the Paidy card state on with conditional writes only（G1-1、G1-2）
  - bc34d79 docs: record dev-cycle gate round 1
  - b6839ba docs: record dev-cycle gate round 2
- 計画で承認した、issue からの逸脱:
  - カードの条件に「申し込み済みでない」「ペイジェント経由の Paidy を使っていない」を追加（要判断 B）
  - 転送の判定を店舗管理者の通常の管理画面に限定（要判断 A。R1-1 で GET に限定）
  - `wc_paidy_show_pr_notice` は更新時に消さない（要判断 C）

## review-loop（PR 前）
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Medium 3（Critical/High 0）、Low 1、対象外 1 | 3（R1-1〜3） | 2（R1-L1、R1-X1） |
| R2 | 新規なし（R1 は 3 件とも解消）、対象外 1 | 0 | 1（R2-X1） |

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Codex | 0 | 0 | 0 | 収束 |
| G1 | Copilot | 2 | 2 | 0 | 未収束 |
| G2 | Copilot | 1 | 0 | 1（誤検知） | 未収束 |
| G3 | Copilot | 0（本文の注意 1 件は既出） | 0 | 1（既出） | 収束（上限の 3 回目） |

### 修正した指摘
| ID | bot | 重大度 | 内容 | コミット | スレッド |
|---|---|---|---|---|---|
| G1-1 | Copilot | Medium | 「あとで」と「今後表示しない」が同時に届くと状態が戻りうる | ee2ccdf | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/357#discussion_r4733591952 |
| G1-2 | Copilot | Medium | 更新時の再表示が、読み直しのあとに保存された `never` を上書きしうる | ee2ccdf | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/357#discussion_r4733591976 |

### 修正しなかった指摘
| ID | bot | 重大度 | 理由 | スレッド |
|---|---|---|---|---|
| G2-1 | Copilot | - | 誤検知（ビルド済みの JS は 530f533 でコミット済みで、カードを含む）。Copilot が G3 で自分で Resolve | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/357#discussion_r4733654144 |
| G3-1 | Copilot | - | レビュー本文の注意（paidy-wc との確認、版が混ざる更新）。PR 本文に記載済み | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/357#issuecomment-7264701953 |

backlog（`docs/review-backlog.md`）: R1-L1（`docs/payment-paidy.md` にカードの記述なし）、R1-X1（`admin-recommendations.spec.ts` も GET の答えを待たない、既存）、R2-X1（GET の操作リンクも転送に飲まれる、一括有効化の直後の 1 回）、G2-1（誤検知）

## 品質ゲート
- CI: b6839ba で green（PR の各 push でも green）
- 品質チェック: composer lint green、composer test-local 1252 件 green
- E2E（wp-env 8891、CI では走らない）: `admin-paidy-card.spec.ts` 5 件、`admin-recommendations` / `admin-settings` 9 件 green
- ミューテーション: 実装時に 13 件中 12 件を検出（残る 1 件は等価なのでコードから削除）。R1 の修正 4 件、G1 の修正 3 件をすべて検出
- 見た目: wp-env 8890（ja、Chrome）で決済タブの先頭のカードを 1280px・782px で確認。wp-env で「あとで」から 181 日後の更新で `again` に戻ることも確認。wp-visual-diff はログインが要る管理画面の新しい UI なので対象外

## 次にできること（人間の判断）
- 文言の確認（PR 本文の「画面」の節。見出し「Paidy のあと払いを導入できます」と本文）
- 保留分の修正: `/dev-cycle fix R2-X1`（`_wpnonce` の付いた GET もフラグを残す）など
- paidy-wc 側の対応（PR 本文の「paidy-wc の調査結果」。無効化でフラグを立てる、転送で Paidy を有効にする、同じ `paidy_pr` の案内）
- マージ（GitHub 上で人間が行う）→ マージ後は `/post-merge`。3.3.0 のバンプで `/release-bump add 357`、スクリーンショット 3（決済タブ）は最後の UI の PR の後で撮り直す
