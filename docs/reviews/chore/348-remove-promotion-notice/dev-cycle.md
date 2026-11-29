# dev-cycle 状態: chore/348-remove-promotion-notice
- CI: あり
- 記録: docs/reviews/chore/348-remove-promotion-notice/
- タスク: issue #348 [販促表示の刷新] T1 今の販促バナーを削除し、残したデータを掃除する（3.3.0、T2 #349 と同じリリース）
- オプション: auto-commit
- 開始: 2026-11-29
- PR: 未作成
- 現在のステップ: 4（push・PR 作成）
- Copilot: 依頼 0 回 / 未収束
- Codex: 依頼 0 回 / 未収束

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-11-29 | 1 | 計画承認。PayPal 終了のお知らせも削除する、Paidy の `paidy_pr` のお知らせは T3（#350）で扱う（ユーザー決定） |
| 2026-11-29 | 2 | 実装コミット f384f36（クラスを掃除用の static だけに、Install・uninstall・テスト）、a66a3ab（promotion-json・除外・readme）、50d8866（PayPal の 4 件の翻訳。.mo の差は 4 件だけ）。composer lint / test-local green（1162 件）。削除前のコードで新しいテスト 4 件がすべて落ちることを確認 |
| 2026-11-29 | 2 | 見た目の確認: wp-env 8890 のダッシュボードを admin で取得（200、販促・PayPal の表示なし、PHP エラーなし）、WP-CLI で admin_notices を実行（外部への要求なし）。表示を消すだけなので wp-visual-diff は対象外 |
| 2026-11-29 | 3 | review-loop R1: Medium 1 件（R1-1 `jp4wc_hide_security_check_notice` の掃除漏れ。このクラスが 2.7.7〜2.9.13 で書いていた）を修正 4f3667b、Low 1 件（R1-L1）と対象外 1 件（R1-X1）を backlog |
| 2026-11-29 | 3 | review-loop R2: APPROVE（R1-1 はミューテーションで解消を確認） |
