# dev-cycle 状態: fix/429-cod-fee-tax-disabled
- CI: あり
- 記録: docs/reviews/fix/429-cod-fee-tax-disabled/
- タスク: #429 税計算を無効にしたストアで、税込の代引き手数料が入力した額より少なくなる(+ backlog R1-L6 のテスト 2 件)
- 開始: 2026-12-22
- 引数: auto-commit
- PR: 未作成
- 現在のステップ: 3(review-loop)
- Copilot: 依頼 0 回 / 未収束
- Codex: 依頼 0 回 / 未収束

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-22 | 1 | 計画承認(要判断事項なし。VAT 免除は今のままでテストで固定) |
| 2026-12-22 | 2 | 実装 16a4748a(fix + テスト 5 件)。修正前は a・b が失敗(1400 / 1406)、c・d・e は通る。一時的な変異 5 種をそれぞれ狙ったテストが捕まえた(差し引きのフラグ → a・b / 計算し直しのフラグ → b / 計算し直しの tax-incl 条件 → b・c / 単純な税率の合計 → d / VAT 免除で止める → e)。品質チェック: `composer lint` green、テストファイルの phpcs 0、`composer test-local` 1656 件 OK(WC 11.2.1)。見た目の確認は対象外(PHP の計算のみ)。KB 08 は変更不要(確認済み) |
