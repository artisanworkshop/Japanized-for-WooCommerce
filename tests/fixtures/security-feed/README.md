# セキュリティ診断の JSON 契約（v1）

JP4WC（クライアント）と wc.artws.info の `artws-security-hub`（サーバー、`plugins/artws-security-hub/`）がやり取りする JSON の形式を、このディレクトリの JSON Schema とサンプルで定める。両者の接点はここだけで、本体とサーバーのテストは同じファイルを読む。

| やり取り | Schema | サンプル |
|---|---|---|
| フィードの manifest（`GET /feed/v1/manifest.json`） | `schema/manifest.schema.json` | `manifest.json` |
| 脆弱性ファイル（`GET /feed/v1/vuln-{plugins,themes,core}.json.gz` を展開したもの） | `schema/vuln-file.schema.json` | `vuln-*.json`（`vuln-*.json.gz` はそのまま配信される形） |
| 無料診断の送信データ（`POST /wp-json/artws-sec/v1/scan` の本文） | `schema/scan-request.schema.json` | `scan-request.json` |
| 削除の申込み（`DELETE /wp-json/artws-sec/v1/site` の本文。JP4WC 3.2.0 から） | `schema/site-delete-request.schema.json` | `site-delete-request.json` |
| 診断の応答（`POST /scan` と `GET /scan/{token}` の 200。レポートと、登録時だけ `site_token`） | `schema/scan-response.schema.json` | `scan-response.json` |
| レポート（診断の応答の `report`） | `schema/report.schema.json` | `report.json` |
| `artws-sec/v1` のエラー応答 | `schema/error.schema.json` | `error-rate-limited.json` |

共通の定義は `schema/common.schema.json`。Schema は JSON Schema draft 2020-12 で、`$id` の `https://wc.artws.info/schema/security/v1/` は識別子（配信はしない）。サンプルの slug・UUID・トークンは架空の値。

`pattern` は JSON Schema（ECMA-262）の意味で、`$` は文字列の末尾にだけ一致する。PHP の `preg_match()` で同じパターンを使うときは `D` 修飾子を付ける（付けないと `$` が末尾の改行の直前にも一致し、`"scn_…\n"` のような値を通す）。WordPress の REST API の引数スキーマの `pattern` は `D` を付けずに照合するので、トークンなど URL に入れる値の検証には使わない。

## Schema で表せない取り決め

### 形式のバージョン
- すべての JSON が `schema_version: 1` を持つ。読む側は 1 以外を受け付けない。
- 書く側は Schema に無い項目を出さない（すべてのオブジェクトが `additionalProperties: false`）。項目を足すときは、先にこの Schema に足す。
- 読む側は Schema を検査に使わず、知らない項目を無視する。項目の追加は後方互換な変更とし、`schema_version` は据え置く。配布済みの JP4WC は更新を強制できないので、新しい項目が無くても動く作りにする。
- enum に値を足すこと（`severity`・`requirement`・`files` の種類・`check_id` の接頭辞など）、項目の削除・改名・意味の変更は互換を壊す変更とする。それでも読む側は、知らない値を持つ要素を読み飛ばし、全体をエラーにしない。
- 互換を壊す変更は `schema_version: 2` とし、新しい URL で並行運用する（フィードは `/feed/v2/`、REST は `artws-sec/v2`）。`/feed/v1/` と `artws-sec/v1` は、使う JP4WC が無くなるまで提供し続ける。
- ただし REST（`POST /scan` の送信データと応答、`artws-sec/v1`）は、それを使う JP4WC（#260）を出すまでは v1 のまま直接変える（サーバー 0.4.0 で `reregister` を削除し、トークンなしの `POST /scan` を常に新しい登録にした）。

### フィード
- 配置: `https://wc.artws.info/feed/v1/manifest.json`。脆弱性ファイルは manifest の `files.<type>.file` を同じディレクトリからの相対名として取得する（`file` はディレクトリを含まない名前に限る）。クライアントは基底 URL をフィルタで差し替えられるようにする（#257）。
- `sha256` は配信する `.json.gz` のバイト列のハッシュ（小文字16進）で、展開後の JSON のハッシュではない。クライアントは「取得 → sha256 検証 → 展開」の順に扱う。
- `.json.gz` は `Content-Type: application/gzip` で、`Content-Encoding: gzip` を付けずに配信する。付けると HTTP クライアントが自動で展開し、sha256 が合わなくなる。
- サーバーは脆弱性ファイルを置いてから manifest を更新する。それでも CDN のキャッシュなどで manifest と脆弱性ファイルの組が食い違うことはあり得るので、クライアントは sha256 が合わなければ前回のデータを使い続ける。
- `count` はファイル内のレコード数（slug ごとの配列の長さの合計）。1件の Wordfence レコードが複数の slug に影響する場合、slug ごとに1件と数える。
- 各レコードの `software.type` はファイルの `type` と、`software.slug` は置かれている slug と一致する。コアのファイルの slug は `wordpress` だけ。
- `stale` が true のとき、サーバーは Wordfence からの更新に失敗して古いデータを配信している。クライアントは「データが古い」旨を表示する。
- `eol.<name>.min_supported` より古い PHP / WordPress / WooCommerce はサポート終了とみなす（`version_compare( 現在, min_supported, '<' )`。V-03）。値はサーバーの管理画面で設定する（サンプルの値は例）。

### 脆弱性レコード
- 項目名は Wordfence Intelligence V3 の production フィードに合わせる。違うのは2点: V3 の `affected_versions`（範囲文字列をキーにしたオブジェクト）を配列にすることと、V3 に無い `reference`（下記）を持つこと。
- バージョン `v` が影響を受けるのは、`affected_versions` のどれか1つの範囲について次の両方が成り立つとき（V3 と同じ判定。比較は `version_compare()`）:
  - `from_version` が `*`、または `from_version < v`、または `from_inclusive` かつ `from_version == v`
  - `to_version` が `*`、または `v < to_version`、または `to_inclusive` かつ `v == to_version`
- インストール済みのバージョンが空のソフトウェア（Version ヘッダーが無いもの）は照合しない。`version_compare( '', … )` は常に「古い」と判定するので、照合すると `from_version: "*"` の範囲で必ず「影響あり」になる。
- slug は WordPress.org と Wordfence の slug で、インストール済みのものとはプラグインのディレクトリ名（単一ファイルのプラグインはファイル名から `.php` を除いたもの）、テーマのディレクトリ名で突き合わせる。
- 同じ `id` のレコードが同じ slug の下に 2 件以上並ぶことがある（1 件の Wordfence レコードが、同じ slug の複数の `software[]`、またはエディションに分かれる場合）。クライアントは、インストール済みの 1 つのコピーについて、同じ `id` は最初に一致した 1 件だけを使う。
- `software.edition`（任意）は、サーバーのエディションの登録表にある slug のレコードだけに付く、そのレコードのエディションのキー（例 `vendor`）。範囲と修正版はサーバーがそのエディション用に書き換えてあるので（下の「V3 からの変換」）、クライアントは読み飛ばしてよい。付いていなければ、どのエディションの記録かは分からない。
- ファイルのトップレベルの `editions`（任意。サーバー 0.9.0、JP4WC 3.4.2 から）は、登録表にあるその種類の slug ごとのエディションの表示用データ（`label` と `major`）。登録表に無い種類のファイルには出さない。書く側は `vulnerabilities` の前に置くが、読む側は順序に頼らない。
  - インストール済みのコピーのエディションは、版の先頭の数字（`/^([0-9]{1,15})(?:\.|$)/`）を `major` に持つエディションがちょうど 1 つのとき、そのエディション。ほかのときは分からないものとする。
  - 表示（どのエディションのコピーか）にだけ使い、照合（どの記録が当たるか）には使わない。範囲はサーバーが書き換えてあるので、照合は上の規則のままでよい。
  - `label` は製品名で、クライアントは翻訳せずプレーンテキストとして表示する。
- `reference` は wordfence.com のそのレコードのページ。データのライセンスがレコードへのリンクを求めるので、レコードを表示する所では必ずリンクする。`copyrights` と `attribution` は V3 の `copyrights` から作り、クライアントは画面に表示する（文言は S1 で実データから写す。サンプルの文言は仮）。

### V3 からの変換（S1 のサーバー）
- V3 の `informational` が true のレコードは除外する。1件のレコードが複数のソフトウェアに影響する場合は、`software[]` の要素ごとに1件ずつ、その slug の下に置く。
- `published` は V3 の文字列（UTC）を `YYYY-MM-DDTHH:MM:SSZ` に直す。無いか解釈できなければ `null`。
- `reference` は V3 の `references` から取らず、`id` から組み立てる（`https://www.wordfence.com/threat-intel/vulnerabilities/id/<id>`。`references` は空のことがある）。
- 同じ slug で別の製品（エディション）を配るソフトウェアは、サーバーの登録表（`Artws_Sec_Editions::REGISTRY`、#395）に載せ、範囲を書き換えてから配る。上の照合の規則（`version_compare()`）のままで、どのクライアントにも正しく効くようにするため。登録表に無い slug のレコードは書き換えない。
  - 範囲ごとに、上限（`*` なら下限）の版の先頭の数字でエディションを決める（決まらなければ V3 の `software[].name` で決める）。ただし、上限があるエディションの最初の版（`2`・`2.0`・`2.0.0` など。そのエディションの版を含まない）の範囲と、下限と上限が別のエディションの数字の範囲は、エディションを決めない。1 件のレコードはエディションごとのレコードに分け、`software.edition` を付ける。修正版は、先頭の数字が別のエディションのものを除く。
  - 下限が `*` の範囲は、同じ Wordfence レコードが下のエディションの範囲も持つときだけ、そのうちいちばん近いエディションの上にある、最初のエディションの帯の下端から始める。上限が `*` の範囲は、同じレコードが上のエディションの範囲も持つときだけ、そのうちいちばん近いエディションの帯の下端の手前までにする。間にある、レコードが触れていないエディションの版は含めたまま。片方のエディションだけを書いたレコードの `*` は、そのまま残す（もう片方が影響を受けないとは書かれていないため）。
  - 版の後ろの数字がリリースの新旧を表さないエディション（`release_parts`。UpdraftPlus の updraftplus.com 版 `2.Y.Z.N` の `N` はアドオンの数）は、範囲と修正版をリリース（先頭 `release_parts` 個。足りない分は 0）で書く。下限はリリース（inclusive）、上限は「上限のリリース以上でいちばん近い修正版のリリース」（exclusive。そういう修正版が無ければ、上限のリリースの最後の数字に 1 を足した版の手前）。同じリリースのどのビルドも同じ側に入る。
  - エディションを決められない範囲を含むもの、`release_parts` のあるエディションで版が数字とドットだけでないもの、書き換えるとそのエディションの版を 1 つも含まなくなる範囲（修正版のリリースが範囲の始まるリリースと同じ。`release_parts` のあるエディションではリリースとして比べ、下限が `*` かエディションの最初のリリースより下なら最初のリリースから数える）を含むもの、書き換えた結果が Schema に合わないものは、書き換えずにそのまま配り、件数を管理画面に出す（通知を減らす方向に倒さない）。
  - `title`・`remediation`・`reference` とクレジットは Wordfence の値のまま。
- 変換したレコードはレコード単位で Schema を検査し、合わないもの（バージョンに空白を含む、64 文字を超えるなど）は除外して件数を記録する。1件の不備でフィード全体を止めない。
- ただし、除外が一定の割合を超えたとき、または件数が前回から大きく減ったとき（閾値は S1 で決める）は、Wordfence 側の形式変更などを疑って生成失敗として扱う。生成に失敗したときは前回のファイルを配信し続けて `stale` を立てる。ほぼ空のフィードを `stale: false` で出すと、クライアントは「脆弱性なし」と表示してしまう。
- `https://wc.artws.info/feed/` は WordPress 本体の RSS の URL でもある。ドキュメントルートに実ディレクトリ `feed/` を作ると、サーバーが `/feed/` を WordPress に渡さなくなりサイトの RSS が壊れるので、ファイルは別の場所に置き `/feed/v1/` だけを Alias（nginx なら location）で配信する。

### 送信データ（POST /scan）
- 同意画面に一覧で示した項目だけを送る。Schema に無い項目（管理者メール、注文の実額、パス、設定値など）は送らない。サーバーは Schema に無い項目を保存しない。
- `revenue_band` と `order_band` は別の同意（既定オフ）を得たときだけ、2つ一緒に含める。同意が無いときはどちらもキーごと省く（片方だけは Schema が拒否する）。
- `software[].version` は各プラグイン・テーマの Version ヘッダーの値をそのまま送る。64 文字（コードポイント数。PHP では `mb_strlen( $v, 'UTF-8' )`）を超えるもの、または制御文字（U+0000〜U+001F、U+007F〜U+009F）を含むものは空文字で送り、サーバーはそのソフトウェアを照合しない。
- `wp_ver`・`wc_ver`・`php_ver`・`jp4wc_ver` は空にできない（Schema が拒否する）。WordPress・WooCommerce・PHP・JP4WC 自身の版で、上の条件に当たる値は無い前提で、空文字で送る規則は適用しない。
- `consent_version` はサーバーが知っている版だけを受け付ける。

### レポート
- 文字列はすべてプレーンテキスト。クライアントはエスケープして表示し、HTML として解釈しない。URL（`reference`）は https のみ。
- `findings` は優先順に並んでおり、クライアントはその順に表示する。`score.total` は4要件のスコアの最小値。
- スコアは JP4WC のセキュリティタブと同じ計算（各要件 100 点から、失敗したチェックごとに重大度で critical 25 / high 15 / medium 8 / low 3 点を引く。V-01 は脆弱性の件数によらず1チェックとして、見つかった中で最も重い重大度で1回引く）。ただし V-01（既知の脆弱性）と V-03（サポート終了）はサーバーが自分で判定し、送信データの `local_findings` のその2つは使わない。
- V-01 は脆弱性レコード1件につき1件の finding で、`reference` はそのレコードのページ。
- 文言は `locale` が `ja` で始まれば日本語、それ以外は英語。

### REST（`artws-sec/v1`、S2）
- HTTPS のみ（http の要求は 403）。応答はすべて `Cache-Control: no-store`。
- 認証は登録ごとのトークン（`site_token`）。サーバーが発行し、自分は SHA-256 のハッシュだけを持つ。クライアントは `Authorization: Bearer <site_token>` で送り、画面・ログ・自分の REST 応答に出さない。
- 登録はトークンで見分け、`site_url` では見分けない。同じ `site_url` の登録がいくつあってもよく（`http://localhost:8888` のような開発環境、トークンを失って登録し直したサイト）、どの登録も他の登録の診断・トークン・レート制限に触れられない。`site_url` は、トークン付きの要求が発行先のサイトから来たかを確かめるのに使う。そのときスキームの違い（http / https）、ホストの大文字小文字、末尾の `/` は同じサイトとみなす。
- `POST /scan`:
  - `Authorization` なしは新しい登録になり、応答に `site_token` を入れる（同じ `site_url` が登録済みでも）。`site_token` が応答に入るのは登録した時だけ。
  - `Authorization` ありはそのトークンの登録で診断する。未知のトークン（削除済み・保存期間切れを含む）と、登録時と別のサイトの `site_url`（サイトの移転、ステージングへの複製）は 401。
  - 401 を受けたクライアントは、保存していたトークンを捨てて `Authorization` なしで送り直す（新しい登録になる）。旧トークンで `DELETE /site` はしない（ステージングに複製されたトークンは本番のものなので、本番のデータを消してしまう）。トークンは発行時の `site_url` と一緒に保存し、今の `site_url` が上の規則で別のサイトなら使わない。
  - 知らないキーは 400 にせず捨てる（保存もしない）。Schema に合わない値・未知の `consent_version` は 400。本文が 1 MB を超えたら 413。
  - レート制限: 1登録（`site_token`）1時間1回、送信元 IP（IPv6 は /64）1時間20回。登録した要求の診断がその登録の1回目。400・401・403・413・503 になった要求は数えない。超過したら 429 で、`data.retry_at` と `Retry-After` ヘッダーに次に実行できる時刻を入れる。
  - サーバーがまだ脆弱性データを持っていないとき・読めないときは 503（何も登録しない）。認証の判定（401）はこれより先に行う。
- `GET /scan/{token}`: `Authorization` が必須。トークンの形式が違う・診断が無い（期限切れ・削除済みを含む）なら 404、診断はあるがトークンが一致しないなら 401。
  - クエリに `site_url` を付けてよい（サーバー 0.7.0 から）。付けた要求は、`site_url` が `common.schema.json` の `site_url` の形でなければ何も引く前に 400、登録時と別のサイトなら 401（`POST /scan` と同じ照合）。付けない要求は今のとおり。JP4WC はこの経路を呼ばない。
- `DELETE /site`: `Authorization` のトークンの登録と、その診断をすべて削除して 204（本文なし）。同じ `site_url` の他の登録は残る。未知のトークンは 401。削除済み・期限切れの場合を含むので、クライアントは 401 を「この登録はもう使えない」として扱い、手元のトークンを捨ててよい。ただし 0.7.0 からは、発行先と別のサイトの `site_url` を付けた要求も 401 で、何も削除しない（下記）。そのためクライアントは、401 のときに「サーバー上のデータを削除した」とは表示しない（JP4WC 3.2.0 から。3.1.x 以前は表示する）。
  - 本文 `{schema_version, site_url}`（`schema/site-delete-request.schema.json`）を付けてよい（サーバー 0.7.0 から。JP4WC 3.2.0 から送る）。付けた要求は、Schema に合わなければ 400、`site_url` が登録時と別のサイトなら 401 で、何も削除しない（`POST /scan` と同じ照合）。判定の順序は https（403）→ 本文の大きさ（413）→ 本文（400）→ トークンと `site_url`（401）。知らないキーは捨てる。読むのは JSON の本文だけで、クエリの `site_url` は読まない。
  - 本文の無い要求（JP4WC 3.1.x 以前）は今のとおりトークンだけで削除する。照合が多重防御として効くのは、古い版が減ってから。
  - クライアントは、トークンと一緒に保存した URL ではなく、送る時点の `home_url()` を送る。URL 置換（`wp search-replace`、移行・ステージングのツール）はシリアライズされた option の中の URL も書き換えるので、本番から複製したステージングではトークンの保存 URL もステージングの URL になり、クライアントの規則（URL が今と違うトークンは使わない）が効かない。今の `home_url()` を送れば、本番のトークンで本番のデータを消す要求をサーバーが 401 で断れる。`home_url()` が `common.schema.json` の `site_url` の形でない（`POST /scan` を送れない）ときは、本文を付けずに送る（400 で手元の削除まで止めないため）。
  - 401 を受けたクライアントは、今のとおり手元のトークン・同意・レポートを消す（画面は「手元のデータを削除した」とだけ言う）。URL 置換でドメインを移した本番の削除もこの 401 になり、旧登録のデータは保存期間で消える（許容。移転後の診断は 401 を受けて登録し直す）。
- 診断は 180 日保存し、それより古いものは毎日削除する。180 日診断の無い登録はトークンごと削除する（その後のトークン付きの要求は 401 になり、新しく登録し直す）。トークンを失った登録の診断は API では消せず、この保存期間で消える。
- エラーの本文は `{schema_version, code, message, data: {status, retry_at?}}`（`schema/error.schema.json`）。`message` は英語のログ用で、クライアントは画面に出さず、ステータスに応じた自分の文言を出す。WordPress 自身が返すエラー（存在しない経路、JSON でない本文など）はこの形でないので、クライアントはステータスで判断する。`code`:

| ステータス | `code` | 意味 |
|---|---|---|
| 400 | `artws_sec_invalid_request` | 本文（`GET /scan/{token}` では `site_url` クエリ）が Schema に合わない |
| 400 | `artws_sec_unknown_consent_version` | サーバーが知らない `consent_version` |
| 401 | `artws_sec_unauthorized` | トークンが無い・合わない、`site_url` が登録時と別のサイト |
| 403 | `artws_sec_https_required` | http で送った |
| 404 | `artws_sec_scan_not_found` | 診断が無い |
| 413 | `artws_sec_request_too_large` | 本文が大きすぎる |
| 429 | `artws_sec_rate_limited` | レート制限 |
| 500 | `artws_sec_server_error` | 保存・読み出しに失敗した（レート制限を確かめられないときも、通さずにこれを返す。登録した要求の診断を保存できなかったときは、登録を取り消す） |
| 503 | `artws_sec_unavailable` | 脆弱性データの準備ができていない |

## 形式を変えるとき
- Schema とサンプルを同じ PR で変え、本体（`composer test-local`）とサーバー（`plugins/artws-security-hub` の `composer test`）の両方のテストを通す。このディレクトリを変える PR では、両方の CI（`testing.yml` と `artws-security-hub.yml`）が走る。
- `vuln-*.json` を変えたら `php tests/fixtures/security-feed/regenerate.php` で `.json.gz` と manifest の `sha256` / `count` を作り直す。
