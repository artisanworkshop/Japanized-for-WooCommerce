# dev-cycle 最終報告: feat/436-hide-atstore-for-delivery
## 開発内容
- タスク: #436 宅配の注文では店頭支払いを出さない設定 / PR #440 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/440
- 計画: 設定 `wc4jp-atstore-hide-for-delivery`(既定オフ)。配送方法があり、店舗受け取りが 1 つも無いときだけ `atstore` を外す。荷物が分かれるときは 1 つでも受け取りなら出し、配送の要らない注文には今までどおり出す(2026-12-24、ユーザー判断)
- コミット:
  - 34cbfb1d feat: add a setting to hide Pay at store for deliveries (#436)
  - 7b43c63e feat: show the Pay at store delivery setting on the Payment tab (#436)
  - 78ea2d2d docs: explain the Pay at store delivery setting (#436)
  - f2a5dcc9 fix: recalculate the classic checkout when WooCommerce selects a method
  - 6c5d3ffb docs: correct when Pay at store shows, and record review round 1 (#436)
  - 32b3e811 fix: stop the classic checkout from updating forever
  - 12c48815 docs: record review round 2 (#436)
  - 475af0bc docs: name the Payment tab as the screen does (#436)
  - e317c405 docs: record dev-cycle gate round 1
- 計画からの逸脱: クラシックの購入手続きの `assets/js/checkout.js` も直した(R1-1、R2-1、R2-2)。**この修正は新しい設定がオフの店舗にも効く**: 選んでいた支払い方法が一覧から消え、WooCommerce が別の方法を自動で選ぶと、合計を計算し直す(続けて 2 回まで)。`readme.txt` の変更履歴は 3.6.0 の bump PR で、設定の追加とこの修正の 2 行を足す

## review-loop(PR 前)
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Medium 1・Low 2 | 3 | 0 |
| R2(APPROVE) | Medium 1・Low 1 | 2 | 0 |

実装中に見つけた範囲外の 1 件(R0-X1、Low)を backlog に記録した。

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Codex | 0 | 0 | 0 | 収束 |
| G1 | Copilot | 1 | 1 | 0 | 未収束 |
| G2 | Copilot | 0 | 0 | 0 | 収束 |

### 修正した指摘
| ID | bot | 重大度 | 内容 | コミット | スレッド |
|---|---|---|---|---|---|
| G1-1 | Copilot | Low | 文書のタブ名が画面と違う | 475af0bc | https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/440#discussion_r5038922614 |

### 修正しなかった指摘
なし

## 品質ゲート
- CI: https://github.com/artisanworkshop/Japanized-for-WooCommerce/actions/runs/51448513740 green(e317c405)
- PHPUnit 1,718 件・`composer lint` green(32b3e811。以後は文書だけの変更)。WC 11.3.1 で代引きと店頭支払いの 168 件が green(34cbfb1d と同じコード。その後に足したスクリプトの検査 1 件は含まない)
- 変異: 判定と設定の 9 通りをすべて検出
- E2E: 購入手続きとマイアカウントの 27 件が green(32b3e811)
- 見た目(7b43c63e のビルド。以後、設定画面のコードと翻訳は変更なし): 「支払方法設定」タブを日本語・1440px で変更前後に撮影。「店頭支払い」の下に 1 段(100px)増えただけで、訳が出る。設定画面の既存の E2E も green(1 件は並列実行中にログインが時間切れになり、単独で流し直して通った)

## 次にできること(人間の判断)
- マージ → `/post-merge`(CLAUDE.md / AGENTS.md の決まりの追記を含む)
- 3.6.0 の公開後: KB 07 の再送、translate.wordpress.org の翻訳 2 件
- backlog の R0-X1 の issue 化: `/backlog-issue`
