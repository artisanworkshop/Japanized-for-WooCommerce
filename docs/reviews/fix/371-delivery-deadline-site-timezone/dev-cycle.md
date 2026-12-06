# dev-cycle 状態: fix/371-delivery-deadline-site-timezone
- CI: あり
- 記録: docs/reviews/fix/371-delivery-deadline-site-timezone/
- タスク: issue #371 日本時間の0時〜9時は『最終集荷時間』が効かず、今日の日付が最初の配達希望日に出る(auto-commit)
- 開始: 2026-12-06
- PR: 未作成
- 現在のステップ: 4(push・PR 作成)
- Copilot: 依頼 0 回 / 未収束
- Codex: 依頼 0 回 / 未収束

## 決定事項(計画承認時、ユーザー確認済み)
- 『最終集荷時間』が空欄・読めない文字 → いつも翌日から(KB に 1 行)
- 旧購入手続きで『配達予約可能開始日』が空のとき今日になる不具合もこの PR で直す(空を 0 として扱う)
- 旧購入手続きの日付の並びの UTC+12 以上のずれは含めない(review-backlog に記録)

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-06 | 1 | 計画承認 |
| 2026-12-06 | 2 | 実装コミット 2 件(6b88a533 fix、4b288f1c docs)、lint・PHPUnit 1348 件・build green。旧ロジックへの変異で新テスト 9 件・開始日の差し戻しで 2 件が赤になることを確認 |
| 2026-12-06 | 3 | review-loop R1: Critical/High 0・Medium 3(R1-1 DST で翌日が飛ぶ、R1-2 空欄の判定のテスト、R1-3 実時間テストの弱さ)を修正 121145c7、Low 3・対象外 4 を backlog。R2 APPROVE(ミューテーション 6/6 CAUGHT) |
