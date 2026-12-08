# dev-cycle 状態: fix/392-settings-field-widths
- CI: あり
- 記録: docs/reviews/fix/392-settings-field-widths/
- タスク: issue #392 設定画面の入力欄の幅を種類ごとにそろえる(案 B)
- 開始: 2026-12-08
- PR: 未作成
- 現在のステップ: 4(push・PR 作成)
- Copilot: 依頼 0 回 / 未収束
- Codex: 依頼 0 回 / 未収束
- 確認ゲート: auto-commit(Step 7 の確認ゲートを飛ばす)

## ログ
| 日時(JST) | ステップ | 内容 |
|---|---|---|
| 2026-12-08 | 0 | wp-env tests サイト(localhost:8891)を WordPress Studio のサイト([::1]:8891)が隠していたことが判明。ユーザーが Studio のサイトを止めることを選択 |
| 2026-12-08 | 1 | 現状・A・B を tests サイトで CSS 注入して撮り比べ、ユーザーが案 B を選択。計画承認 |
| 2026-12-09 | 2 | ブランチ作成(upstream/main e2421202 から)。main のままの `npm run build` はコミット済みの成果物と一致 |
| 2026-12-09 | 2 | 実装コミット 3 件(d63e6491 fix: CSS、afa21c00 docs: screenshot 2-5、b2677c9f test: E2E)。composer lint green、PHPUnit 1451 件 green。見た目: ブランチのビルドと「main + 注入した案 B」は 6 タブで同一(アフィリエイトは入力欄の角 11 画素が輝度 1 の揺れ)、一般設定とセキュリティ(screenshot-8 の状態)は main と画素単位で同一。stylelint は既存 25 件 → 19 件、新しい行にエラーなし |
| 2026-12-09 | 3 | review-loop R1 開始(スナップショット d2a8072c)。Studio が [::1]:8891 を持ったままなので、ブラウザだけ localhost→127.0.0.1 にした設定(scratchpad の pw.config.js)で E2E: admin-settings + admin-paidy-card 11 件中 8 件 green、新しい幅のテストも green。失敗 3 件は Node 側の `request` で REST を呼ぶテスト(Studio が答えて rest_no_route)で環境起因。mutate-check で built CSS から新しい 3 ルールを外すと新しいテストだけが落ちる(CAUGHT, --only) |
| 2026-12-09 | 3 | R1: High 1(R1-1 PRO のタブが `<Panel>` を使うので `.components-panel` ブロックは生きていた)・Medium 1(R1-2 WP 6.7/6.8 でセレクトの上限が当たらない)を 909a0e54 で修正。Low 3 件を backlog へ。PRO 構造の描画は main と一致、WP 6.8/6.7 の components でセレクト 400px、本体 6 タブは画素単位で前と同じ(撮り直し不要) |
| 2026-12-09 | 3 | R2 APPROVE(R1-1・R1-2 解消、新規 Critical/High なし、Low R2-1 を backlog へ)。review-loop 終了 |
