# dev-cycle 最終報告: feat/377-law-shortcode-guide

## 開発内容
- タスク: issue #377「『特定商取引法』のタブに、ショートコード [jp4wc_law] と使い方の案内がない」
- PR: #415 https://github.com/artisanworkshop/Japanized-for-WooCommerce/pull/415(milestone Version 3.5.0、`Closes #377`)
- 承認された計画の要約:
  - タブの先頭(パネルの中、未入力のお知らせの上)に案内を出す。内容は次の 4 つ
    - 説明の 1 文
    - `[jp4wc_law]` と「ショートコードをコピー」ボタン(`useCopyToClipboard`、`speak()`)
    - 使える HTML の 1 文(a・br・strong・b)
    - 消費者庁の特定商取引法ガイド(通信販売)へのリンク(`ExternalLink`、UTM なし)
  - ユーザーの決定: コピーボタンを付ける。使える HTML タグを 1 文で書く
  - i18n 5 件(.pot / .po / .mo / JSON)、PHPUnit 1 本、E2E 2 本
  - 文書: readme の FAQ に 1 問と Screenshots の 4 の説明、docs/law.md(タグの一覧の誤りを直す)、KB 10 に 1 文、FAQ の原稿 `faq/law-shortcode.md`
  - screenshot-4 を撮り直す
- コミット:
  - a9974c16 feat: show how to put the law items on a page
  - 48398448 test: pin the law tab's shortcode guide and the HTML it names
  - 4a6cab9b docs: explain how to put the law items on a page
  - 341224df docs: record dev-cycle state for the law shortcode guide
  - 39636c56 docs: record review-loop round 1 for the law shortcode guide
  - (この報告のコミット: G1 の記録と最終報告)
- 設計ドキュメントからの逸脱(PR 本文に明記):
  - issue の「改行は `<br>` と書きます」は書かない(#374 で不要になったため)
  - issue にない FAQ の原稿を足した(KB の README の規則に従ったもの)

## review-loop(PR 前)
| ラウンド | 指摘 | 修正 | backlog |
|---|---|---|---|
| R1 | Critical / High / Medium 0、Low 8、範囲外 1 | 0 | Low 8(R1-L1〜L8)+ 範囲外 1(R1-X1)。既存の backlog 行(docs/law.md のタグの一覧)を更新 |

R1 で APPROVE。自分のレビューと独立サブエージェントの敵対的レビューを突き合わせた。

## Codex / Copilot ゲート
| ラウンド | bot | 新規指摘 | 修正 | 保留 | 状態 |
|---|---|---|---|---|---|
| G1 | Codex | 0 | 0 | 0 | 収束(Didn't find any major issues) |
| G1 | Copilot | 0 | 0 | 0 | 収束(レビュー 2 本とも Approval recommended) |

### 修正した指摘
なし

### 修正しなかった指摘(PR 上で未解決のまま残してある)
なし(bot の指摘は 0 件)。review-loop の Low 8 件は backlog にある:
- R1-L1: FAQ の原稿の「3.5.0 から」がコピーボタンにしか掛からない
- R1-L2: 案内が未入力のお知らせより前にある
- R1-L3: ショートコードの名前のフィルター(`jp4wc_law_jp4wc_shortcode_tag`)を使ったサイトでも、`[jp4wc_law]` を表示・コピーする
- R1-L4: PHPUnit のタグの一覧がタブの文とつながっていない
- R1-L5: docs/law.md の「文字だけが残ります」は言い過ぎ
- R1-L6: translators コメントが無い
- R1-L7: 英語の名前がそろわない
- R1-L8: コピーの失敗を知らせない

## 品質ゲート
- CI: Testing run https://github.com/artisanworkshop/Japanized-for-WooCommerce/actions/runs/49412832351 green(39636c56)
  - PHPCS
  - PHP 8.5 / WP latest / WC latest
  - PHP 8.4 / WP 6.9 / WC 10.6.2
  - PHP 8.3 / WP 6.7 / WC 10.2.2
- 品質チェック:
  - `composer lint` green、`composer test-local` green(PHPUnit 1,577 件)
  - `wp-scripts lint-js` / `lint-style` の新しい行にエラーなし
- E2E: `admin-law-settings.spec.ts` + `admin-settings.spec.ts` の 19 件 green。ミューテーション 3 件をすべて捕まえた(ref を外す / 別の文字をコピー / URL を変える)
- 見た目: screenshot-4 を撮り直した(日本語、2 倍、2476×4472)。旧画像との差は挿入した案内のブロックだけ(上 514 行と、288px ずらした下側が一致)。`wp-visual-diff` はフロントのページ向けなので使っていない(管理画面だけの変更)

## 次にできること(人間の判断)
- backlog の Low を直すなら、マージ前にこのブランチで(`/dev-cycle fix R1-L1` など。L6・L7 は msgid か .pot が変わるので i18n 一式)
- マージ(GitHub 上で人間が行う)→ マージ後は `/post-merge`
- マージ後: bump PR #411 に `release-bump add 415`(Added の 1 行。文案は PR 本文にある。changelog は 4,815 / 5,000 語)
- 3.5.0 のタグの後:
  - translate.wordpress.org に、新しい 5 件だけの PO と readme の FAQ を取り込む
  - KB `kb/10-commercial-law.md` と `faq/law-shortcode.md` を saai-knowledge-sync で送る
