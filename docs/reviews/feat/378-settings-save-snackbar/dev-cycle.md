# dev-cycle 状態: feat/378-settings-save-snackbar
- CI: あり
- 記録: docs/reviews/feat/378-settings-save-snackbar/
- タスク: issue #378 『JP4WC 設定』の保存の通知を画面下のスナックバーに出す（auto-commit）
- 開始: 2026-12-15
- PR: #416 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/416
- 現在のステップ: 8(完了。マージ待ち)
- Copilot: 依頼 2 回 / 収束(G2 で G1-1 の繰り返しのみ)
- Codex: 依頼 1 回 / 収束(G1 で新規指摘なし)

## 決定（2026-12-15、計画承認時）
- 成功 → 画面下のスナックバー（自動で消える）
- 保存の失敗 → 同じ場所のスナックバーで × で閉じるまで残す。読み込みの失敗はページ上の Notice のまま
- 日本語訳 → 「設定を保存しました。」（msgid は変えない）

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-15 | 1 | 計画承認（snackbar / 失敗も snackbar で残す / 「設定を保存しました。」） |
| 2026-12-15 | 2 | 実装コミット 3 件（c765c2d4 feat / e134babb i18n / 3fe87969 E2E）。composer lint green、PHPUnit OK (1577)、E2E 新規 8/8 + 既存の設定画面 spec 61/61。変異（main の Settings.js/scss → 7/8 失敗、失敗を自動消去 → 失敗、管理メニューの余白なし → 失敗）で spec が落ちることを確認。dev サイト（ja）で 1280/900/700px・上端・失敗のスクリーンショットを目視 |
| 2026-12-15 | 3 | review-loop R1(Medium 3 件修正: 899b1b1f・94b18954・d2755725、Low 4 件同時修正、対象外 4 件 + Low 1 件 backlog)→ R2 APPROVE(R2-1 修正 fd028e74、R2-2 backlog) |
| 2026-12-15 09:50 | 4 | upstream へ push(HEAD c44aa5db、T=2026-12-15T00:49:53Z)、PR #416 作成(milestone Version 3.5.0、enhancement) |
| 2026-12-15 10:00 | 7 | G1: CI green、Codex 0 件(収束)、Copilot スレッド 0・本文 1 件(G1-1 PRO の E2E のセレクター、R1-X1 と同じ → 保留)。修正なし(auto-commit) |
| 2026-12-15 10:12 | 7 | G2(Copilot のみ、650cb93e): スレッド 0、本文は G1-1 の繰り返し → 収束。CI green |
| 2026-12-15 10:15 | 8 | 最終報告 |
