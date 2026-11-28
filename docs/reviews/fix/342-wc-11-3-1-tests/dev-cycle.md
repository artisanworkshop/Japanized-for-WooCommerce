# dev-cycle 状態: fix/342-wc-11-3-1-tests
- CI: あり
- 記録: docs/reviews/fix/342-wc-11-3-1-tests/
- タスク: issue #342 WooCommerce 11.3.1 で落ちる COD 手数料・配送時間帯の Store API テストを直す（テストだけ。3.2.0 のタグの前）
- オプション: auto-commit
- 開始: 2026-11-28
- PR: #343 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/343
- 現在のステップ: 完了
- Copilot: 依頼 1 回 / 収束（G1 で新規指摘なし）
- Codex: 依頼 1 回 / 収束（G1 で新規指摘なし）

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-11-28 | 1 | 計画承認（調査結果は #342 のコメント） |
| 2026-11-28 | 2 | 実装コミット f387832。WC 11.3.1 の環境（PHP 8.5）と WC 11.2.1 の環境の両方で composer test-local green（各 1150 件）。ミューテーション: JP4WC の拒否の throw を外すと直接呼ぶテスト 6 件が WC 11.3.1 でも落ちる（CAUGHT）。WooCommerce 以外のファイルの非推奨は今までどおりテストを落とす（一時的なテストで確認して削除） |
| 2026-11-28 | 3 | review-loop R1: Medium 2 件（R1-1 非推奨を捨てる範囲、R1-2 フックの登録）を修正、Low 4 件と対象外 2 件を backlog |
| 2026-11-28 | 3 | review-loop R2: APPROVE |
| 2026-11-28 13:38 | 4 | upstream に push（a76931d、T=2026-11-28T04:38:11Z）、PR #343 作成 |
| 2026-11-28 14:18 | 5-7 | CI green（run 46109783315）。G1: Copilot・Codex とも新規指摘なし → 両方収束 |
| 2026-11-28 | 8 | 最終報告 |
