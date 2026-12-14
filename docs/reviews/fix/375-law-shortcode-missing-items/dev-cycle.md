# dev-cycle 状態: fix/375-law-shortcode-missing-items
- CI: あり
- 記録: docs/reviews/fix/375-law-shortcode-missing-items/
- タスク: #375 [jp4wc_law] は項目が1つ空だと表を丸ごと消し、管理者向けの案内をお客様に見せる（+ #376 電話番号のヘルプ文）
- 開始: 2026-12-14
- 引数: auto-commit
- PR: #409 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/409
- 現在のステップ: 完了（最終報告）
- Copilot: 依頼 1 回 / 収束（G1 で新規指摘なし）
- Codex: 依頼 1 回 / 収束（G1 で新規指摘なし）

## ユーザーの決定（計画時）
- #376 はヘルプ文だけ（必須にしない）。この PR に含める
- 必須項目がすべて空のとき、ゲストには何も出さない
- タブの警告は編集中の値で判定する

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-14 | 1 | 計画承認（#375 + #376 ヘルプ文、必須の一覧は PHP から jp4wcSettings.lawRequired で渡す） |
| 2026-12-14 | 2 | 実装コミット 3 件（16aba203 fix、54a3458b screenshot-4、d14af93e KB 原稿）。composer lint green、PHPUnit 1554 件 green、新テスト 11 件のうち 8 件が旧来の jp4wc_law() で失敗（同梱の訳のテストはラッパーを外すと失敗）、E2E admin-law-settings 4 件・admin-settings 6 件 green。lint-js: 新しい行にエラーなし（localStorage・'Saving...' の 3 件は main から） |
| 2026-12-14 | 2 | 見た目: tests サイトの [jp4wc_law] ページ（ゲスト、1280/390）。全項目入力で upstream/main と画素単位で同一（compare exit 0、--allow-same-dom: img も CSS も無いページ）。所在地が空のとき、変更前は案内の文だけ、変更後は所在地の無い表（意図どおり）。管理者の表示で案内・一覧・リンクが表の上に出ることを目で確認。ページと値は片付け済み |
| 2026-12-14 | 3 | review-loop R1: Medium 1 件（R1-1 全角スペース・NBSP の判定が PHP と JS で違う）を 6ee3522f で修正、Low 7 件・対象外 2 件を backlog へ。PHPUnit 1556 件・E2E 4 件 green |
| 2026-12-14 | 3 | review-loop R2: R1-1 解消、新規 Critical/High なし → APPROVE。Low 2 件（R2-L1 JIT 無効時の正規表現、R2-L2 U+FEFF のテスト）を backlog へ |
| 2026-12-14 | 4 | upstream へ push（HEAD f532b305、T=2026-12-14T05:01:45Z）、PR #409 作成（milestone Version 3.5.0） |
| 2026-12-14 | 5-6 | CI green（f532b305）、Codex（@codex review）と Copilot に依頼。両方とも応答 |
| 2026-12-14 | 7 | G1: Copilot 新規 0（Approval recommended）、Codex 新規 0（Didn't find any major issues）→ 両方とも収束 |
| 2026-12-14 | 8 | 最終報告（final-report.md） |
