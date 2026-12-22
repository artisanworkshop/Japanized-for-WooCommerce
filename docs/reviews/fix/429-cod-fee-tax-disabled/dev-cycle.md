# dev-cycle 状態: fix/429-cod-fee-tax-disabled
- CI: あり
- 記録: docs/reviews/fix/429-cod-fee-tax-disabled/
- タスク: #429 税計算を無効にしたストアで、税込の代引き手数料が入力した額より少なくなる(+ backlog R1-L6 のテスト 2 件)
- 開始: 2026-12-22
- 引数: auto-commit
- PR: #432 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/432
- 現在のステップ: 完了(最終報告 final-report.md。マージ待ち)
- Copilot: 依頼 1 回 / 収束(G1 で新規指摘なし)
- Codex: 依頼 1 回 / 収束(G1 で新規指摘なし)

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-22 | 1 | 計画承認(要判断事項なし。VAT 免除は今のままでテストで固定) |
| 2026-12-22 | 2 | 実装 16a4748a(fix + テスト 5 件)。修正前は a・b が失敗(1400 / 1406)、c・d・e は通る。一時的な変異 5 種をそれぞれ狙ったテストが捕まえた(差し引きのフラグ → a・b / 計算し直しのフラグ → b / 計算し直しの tax-incl 条件 → b・c / 単純な税率の合計 → d / VAT 免除で止める → e)。品質チェック: `composer lint` green、テストファイルの phpcs 0、`composer test-local` 1656 件 OK(WC 11.2.1)。見た目の確認は対象外(PHP の計算のみ)。KB 08 は変更不要(確認済み) |
| 2026-12-22 | 3 | review-loop R1 APPROVE(C/H/M なし、Low 6。独立サブエージェントが WC 11.2.1 / 11.3.1 で裏取り)。差分が書いた文言・テストの Low 5 件(L1〜L4・L6)を 17164121 で修正、L5 は backlog。R2 APPROVE(コメントとテストの後始末のみ)。品質チェック green(1656 件) |
| 2026-12-22 | 4 | upstream に push(eccd2a8b、T=2026-12-22T01:30:38Z)、PR #432 作成(milestone 3.5.1、bug) |
| 2026-12-22 | 6 | G1: `--wait-ci --request-codex` で CI の後に Codex・Copilot へ依頼 |
| 2026-12-22 | 7 | G1: CI green(run 50945344418)の後に依頼。Copilot 2 レビューとも Approval recommended・指摘なし、Codex「Didn't find any major issues」。両 bot 収束、修正なし |
| 2026-12-22 | 8 | 最終報告。両 bot 収束、修正・保留なし |
| 2026-12-22 | 8 後 | ユーザー判断で、VAT 免除のコメントを拠点の住所の場合に限定し、backlog に R1-L1 補足を追記 |
