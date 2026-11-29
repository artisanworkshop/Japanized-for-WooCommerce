# dev-cycle 最終報告: chore/348-remove-promotion-notice

## 開発内容
- タスク: #348 [販促表示の刷新] T1 今の販促バナーを削除し、残したデータを掃除する（3.3.0、T2 #349 と同じリリース）
- PR: #355 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/355
- 計画の要約:
  - `JP4WC_Admin_Notices` から、販促バナー（wc.artws.info の JSON の取得を含む）、PayPal 終了のお知らせ、閉じる処理、使われていない AJAX、シングルトンを削除した。
  - ファイルは更新中に版が混ざるリクエストのために残し、クラスには掃除用の static `delete_leftovers()`（Install から）と `uninstall()`（uninstall.php から、全サイト）だけを置いた。
  - `promotion-json/` とその除外の行、readme の External Services の行、PayPal の翻訳 4 件を削除した。
- ユーザーの決定:
  - PayPal 終了のお知らせも削除する。
  - Paidy の `paidy_pr` の案内は T3 #350 で扱う（#350 にコメントで追記済み）。
- コミット:
  - f384f36 chore: remove the promotional admin notice and the PayPal notice (#348)
  - a66a3ab chore: drop the promotion content and its exclusions and readme entry (#348)
  - 50d8866 chore: drop the PayPal notice strings from the translations (#348)
  - 4f3667b fix: also remove the security checklist notice dismissal (#348)
  - b90bfae docs: record the review loop of #348
- 設計ドキュメントからの逸脱: なし

## review-loop（PR 前）
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Medium 1（R1-1）、Low 1（R1-L1）、対象外 1（R1-X1） | 1 | 2 |
| R2 | 新規なし（APPROVE） | — | — |

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Copilot | 1（本文の注意。対応済み） | 0 | 0 | 収束 |
| G1 | Codex | 0 | 0 | 0 | 収束 |

### 修正した指摘
なし（ゲートで直すものはなかった）

### 修正しなかった指摘
| ID | bot | 重大度 | 理由 | スレッド |
|---|---|---|---|---|
| G1-1 | Copilot | Low | T2 と同じリリースに入れる順番の注意。PR 本文で既に明記している | なし（レビュー本文） |

## 品質ゲート
- CI: green（b90bfae、PR の 3 ジョブ）/ 品質チェック: `composer lint` green、`composer test-local` green（1162 件）
- 見た目: 表示を消すだけなので wp-visual-diff は対象外。wp-env のダッシュボード（admin、200、販促・PayPal のお知らせなし、PHP エラーなし）と、WP-CLI の `admin_notices`（外部への要求なし）で確認した

## 次にできること（人間の判断）
- マージ（GitHub 上で人間が行う）→ マージ後は `/post-merge`。T2（#349）が main に入るまで、3.3.0 のバンプ PR のマージとタグの push はしない
- 3.3.0 のバンプでは `/release-bump add 348` で changelog（Removed）と Upgrade Notice（External Services の変更）を足す
- backlog の R1-X1（`jp4wc_security_settings`・`wc4jp-paypal` の掃除）を Issue にするか
