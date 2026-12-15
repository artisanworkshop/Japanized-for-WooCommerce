# dev-cycle 状態: feat/378-settings-save-snackbar
- CI: あり
- 記録: docs/reviews/feat/378-settings-save-snackbar/
- タスク: issue #378 『JP4WC 設定』の保存の通知を画面下のスナックバーに出す（auto-commit）
- 開始: 2026-12-15
- PR: 未作成
- 現在のステップ: 3(review-loop)
- Copilot: 依頼 0 回
- Codex: 依頼 0 回

## 決定（2026-12-15、計画承認時）
- 成功 → 画面下のスナックバー（自動で消える）
- 保存の失敗 → 同じ場所のスナックバーで × で閉じるまで残す。読み込みの失敗はページ上の Notice のまま
- 日本語訳 → 「設定を保存しました。」（msgid は変えない）

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-15 | 1 | 計画承認（snackbar / 失敗も snackbar で残す / 「設定を保存しました。」） |
| 2026-12-15 | 2 | 実装コミット 3 件（c765c2d4 feat / e134babb i18n / 3fe87969 E2E）。composer lint green、PHPUnit OK (1577)、E2E 新規 8/8 + 既存の設定画面 spec 61/61。変異（main の Settings.js/scss → 7/8 失敗、失敗を自動消去 → 失敗、管理メニューの余白なし → 失敗）で spec が落ちることを確認。dev サイト（ja）で 1280/900/700px・上端・失敗のスクリーンショットを目視 |
