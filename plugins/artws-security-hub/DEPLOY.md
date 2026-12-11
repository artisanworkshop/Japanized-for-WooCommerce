# wc.artws.info への反映手順（artws-security-hub）

wc.artws.info に artws-security-hub を入れて、脆弱性フィード（`/feed/v1/`）と無料診断の REST API（`/wp-json/artws-sec/v1/`）を動かすまでの手順。上から順に進め、各節の「確認」で結果を確かめる。

- 対象の版: 0.7.0
- 仕組みや設定値の理由: [README.md](README.md)
- JP4WC とやり取りする JSON の決まり: [契約 README](../../tests/fixtures/security-feed/README.md)

| 状況 | 進め方 |
|---|---|
| 初めて入れる | 1 から 9 まで |
| 新しい版に更新する | [10. 更新するとき](#10-更新するとき) |
| うまく動かない | [11. 困ったとき](#11-困ったとき) |

---

## 1. 事前に用意するもの

- [ ] WordPress 6.7 以上、PHP 8.3 以上（zlib 拡張。gz を作るのに使う）
- [ ] HTTPS で配信されていること（無料診断の API は http の要求を 403 で断る）
- [ ] Wordfence Intelligence V3 の API キー（2026-10-20 に決めたアカウントで発行したもの）
- [ ] `wp-config.php` を編集できること
- [ ] Web サーバーの設定（nginx の `location` / Apache の VirtualHost）を変えられること。Pressable では変えられないので、代わりに `htdocs/custom-redirects.php` を置ける SFTP か SSH（[5-2](#5-2-pressable-で-custom-redirectsphp-を置く)）
- [ ] データベースのユーザーが、表の作成・変更（CREATE / ALTER / INDEX / DROP）をできること
- [ ] あると楽なもの:
  - SSH と WP-CLI（確認のコマンドに使う。Pressable では、MyPressable のサイトの Collaborators タブにある SSH Username / Password で `ssh.pressable.com` に入る。SFTP も同じ認証情報で `sftp.pressable.com`）
  - 手元に `curl` と `jq`

## 2. `wp-config.php` に定数を入れる

`/* That's all, stop editing! */` の行より上に足す。このリポジトリは公開されているので、キーはここにだけ書き、コード・チャット・issue には貼らない。

```php
// 必須: Wordfence Intelligence V3 の API キー。
// wordfence-cli の CLI ライセンスキーを使う場合は、頭に cli- を付けた値にする。
define( 'ARTWS_SEC_WORDFENCE_API_KEY', '...' );

// 任意: フィードを書き出す場所。省略すると wp-content/artws-security-feed/v1
// define( 'ARTWS_SEC_FEED_DIR', '/path/to/artws-security-feed/v1' );

// CDN・リバースプロキシの背後にあるときだけ: 送信元 IP が入る $_SERVER のキー
// （Cloudflare なら HTTP_CF_CONNECTING_IP）。プロキシが必ず上書きするヘッダーを選ぶ。
// プロキシを置かないとき（wc.artws.info は Cloudflare を DNS only にしている。5-2）は入れない。
// プロキシを通らない要求はこのヘッダーを自由に書けるので、入れると送信元 IP の枠を逃れられる。
// define( 'ARTWS_SEC_CLIENT_IP_HEADER', 'HTTP_CF_CONNECTING_IP' );

// 6-1 でサーバーの cron を短い間隔（15 分おきなど）で回すときだけ。Pressable では入れない（最初から true。6-2）
// define( 'DISABLE_WP_CRON', true );
```

TLS をプロキシ（CDN・ロードバランサー）で終えている場合は、WordPress から見て https になるようにする。これをしないと、無料診断の要求がすべて 403 になる。プロキシがこのヘッダーを必ず上書きする構成のときだけ、次を使う。

```php
if ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === $_SERVER['HTTP_X_FORWARDED_PROTO'] ) {
	$_SERVER['HTTPS'] = 'on';
}
```

## 3. ZIP を作る（手元）

JP4WC のタグやリリースとは連動しない。リポジトリの直下で次を実行する。

```bash
rm -rf dist/artws-security-hub && mkdir -p dist/artws-security-hub
rsync -a --exclude-from=plugins/artws-security-hub/.distignore plugins/artws-security-hub/ dist/artws-security-hub/
(cd dist && rm -f artws-security-hub.zip && zip -r artws-security-hub.zip artws-security-hub && rm -rf artws-security-hub)
```

`dist/artws-security-hub.zip` ができる。`dist/` は `.gitignore` と JP4WC の `.distignore` に入っているので、コミットにも JP4WC の ZIP にも入らない。`vendor/`・`tests/`・`hosting/`・README などは `plugins/artws-security-hub/.distignore` で除かれる（実行時に Composer の依存は使わない。`hosting/` は 5-2 で別に置く）。

## 4. アップロードして有効化する

1. 管理画面 > プラグイン > 新規追加 > プラグインのアップロードで `dist/artws-security-hub.zip` を選ぶ。
   - 2 回目以降は「現在のものをアップロードしたもので置き換える」を選ぶ。
2. 「Artws Security Hub」を有効化する。
   - 有効化で、表 4 つ（`{prefix}artws_sec_sites` / `_scans` / `_limits` / `_vulns`）を作る。
   - 毎日の取り込み・毎時の見張り・毎日の削除の予定も入る。

`Update URI: false` なので、WordPress.org から同名のプラグインの更新が届くことはない。

**確認**（WP-CLI）

```bash
wp option get artws_sec_db_version
# → 2

wp cron event list --fields=hook,next_run_relative,recurrence | grep artws_sec
# → artws_sec_feed_update（daily）、artws_sec_feed_watchdog（hourly）、artws_sec_scan_cleanup（daily）
```

## 5. `/feed/v1/` を配信する

フィードのファイルは `ARTWS_SEC_FEED_DIR`（既定 `wp-content/artws-security-feed/v1/`）に書かれる。`/feed/` は WordPress の RSS の URL なので、ドキュメントルートに `feed/` ディレクトリは作らない。`/feed/v1/` だけを、このディレクトリのファイルとして返す。

- Web サーバーの設定を変えられる → [5-1](#5-1-web-サーバーで-alias-を作る)
- 変えられない（Pressable。wc.artws.info は 2026-10 時点でこちら）→ [5-2](#5-2-pressable-で-custom-redirectsphp-を置く)

どちらの場合も次を守る。確認は 7 で取り込みを済ませてから、8 で行う。

- `.json.gz` に `Content-Encoding: gzip` を付けてはいけない。付けると JP4WC 側が自動で展開してしまい、sha256 が合わなくなる。
- リダイレクトにしない。JP4WC はフィードの要求でリダイレクトをたどらないので、`/feed/v1/` の URL のまま中身を返す。
- CDN を挟むなら、`/feed/v1/` はキャッシュさせない。CDN は拡張子で gz だけをキャッシュすることがある（Cloudflare の既定では `.gz` はキャッシュし、`.json` はしない）。すると更新の後しばらく、新しい manifest と古い gz が組みになる。JP4WC は sha256 が合わない日は取り込まず、次に取りに行くのは翌日なので、取得の時刻がその時間帯に当たるサイトは毎日更新を逃す。

### 5-1. Web サーバーで Alias を作る

nginx（`server` ブロック内。パスは実際の場所に直す）:

```nginx
location ^~ /feed/v1/ {
    alias /path/to/wp-content/artws-security-feed/v1/;
    location ~ /\. { deny all; }            # 書き込み途中の一時ファイル
    types {
        application/json json;
        application/gzip gz;
    }
    gzip off;                               # .json.gz を二重に圧縮しない
    add_header Cache-Control "no-store";    # CDN にもキャッシュさせない（節 5 の CDN の項目）
}
```

Apache（サーバー設定か VirtualHost。`.htaccess` では Alias を使えない）:

```apache
Alias /feed/v1/ /path/to/wp-content/artws-security-feed/v1/
<Directory /path/to/wp-content/artws-security-feed/v1/>
    Require all granted
    Options -Indexes
    RemoveEncoding .gz
    AddType application/gzip .gz
    AddType application/json .json
    # CDN にもキャッシュさせない（節 5 の CDN の項目）
    Header set Cache-Control "no-store"
    <FilesMatch "^\.">
        Require all denied
    </FilesMatch>
</Directory>
```

設定を読み込み直す（`nginx -t && systemctl reload nginx` / `apachectl configtest && systemctl reload apache2` など）。

### 5-2. Pressable で custom-redirects.php を置く

Pressable では nginx の設定を変えられないが、`htdocs/custom-redirects.php` が WordPress より前に PHP で動く。nginx はディスクにあるファイルをそのまま返し、ファイルの無い URL だけがこの PHP に来る。`/feed/v1/` には実ファイルが無いので、ここで `wp-content/artws-security-feed/v1/` のファイルを読んで返す。中身は [hosting/pressable/custom-redirects.php](hosting/pressable/custom-redirects.php)。

- 返すのは 4 つの名前（`manifest.json` と `vuln-{plugins,themes,core}.json.gz`）への GET / HEAD だけ。ほかの要求はそのまま WordPress に渡すので、`/feed/`（RSS）は変わらない。
- 応答には `Cache-Control: no-store` を付け、PHP の出力圧縮を切る（`Content-Encoding` を付けない）。custom-redirects.php の出力は Pressable のページキャッシュ（Batcache）にも入らない。
- 取得 1 回ごとに PHP のワーカーを 1 つ使う。

1. **Light Weight 404s をオフにする**: MyPressable の Settings > Performance。オンだと、一部の静的ファイルの拡張子では PHP を通さずに 404 を返すので、custom-redirects.php が動かない。
2. **ファイルを置く**: SFTP（`sftp.pressable.com`）で `htdocs/custom-redirects.php` としてアップロードする。
   - 置く前に手元で構文を確かめる: `php -l plugins/artws-security-hub/hosting/pressable/custom-redirects.php`。このファイルが壊れていると、サイトのすべてのページが止まる。
   - 既に `htdocs/custom-redirects.php` があるときは置き換えない。このファイルの `<?php` より後ろを、既存のファイルの `<?php` のすぐ後に貼る（ほかのリダイレクトより先に動くように）。
   - `ARTWS_SEC_FEED_DIR` を既定から変えたときは、ファイルの中のパス（`/wp-content/artws-security-feed/v1/`）も直す。WordPress を読み込む前に動くので、wp-config.php の定数は使えない。
   - 置いたら、プロキシを外す前に 8 の「脆弱性フィード」の curl（`dig` 以外。この時点では Cloudflare の IP が出る）で `/feed/v1/` を確かめておく。応答が `no-store` なので、Cloudflare を通っていてもキャッシュされない（`cf-cache-status: BYPASS`）。
3. **Cloudflare のプロキシを外す**（Pressable の推奨。理由は下の「あわせて確かめること」）
   1. 先に Pressable の証明書を確かめる。Cloudflare の DNS で wc.artws.info の A レコードの値（Pressable の IP）を見て、Cloudflare を通さずにつなぐ。

      ```bash
      curl -sv --resolve wc.artws.info:443:<A レコードの値> https://wc.artws.info/ -o /dev/null 2>&1 | grep -E 'subject:|expire date:|verify'
      ```

      `SSL certificate verify ok.` と、先の日付の expire date が出ればよい。subject は `CN=tls.automattic.com` でよい（Automattic の共用の証明書で、wc.artws.info はその別名の 1 つ。verify ok なら含まれている）。出ないときは、次の手順で DNS only にした直後に、MyPressable の Domains タブで wc.artws.info の Actions ▼ > Retry SSL を押す。Pressable の証明書は DNS が Pressable を指していると自動で発行される（成功すれば 1 分ほどで有効になる）。
   2. Cloudflare の DNS で、wc.artws.info を指すレコード（A。www があればそれも）の Proxy status を Proxied（橙の雲）から DNS only（灰色の雲）にする。
   3. 自分で入れた AAAA レコードがあれば、Pressable の案内に従って消す（AAAA が別の場所を指していると、証明書を発行するときの確認がそちらへ行く）。

あわせて確かめること:

- プロキシを外すと、Cloudflare のキャッシュ・WAF・ルールなど、プロキシを使う機能は wc.artws.info に効かなくなる。DNS の管理はそのまま Cloudflare で続けられる。代わりに、Pressable の WAF・レート制限・DDoS 対策が本当の送信元を見て働く。プロキシを通すと、送信元が Cloudflare に置き換わって Pressable の防御が見えなくなり、正しい要求を誤って止めることもある、と Pressable は書いている。
- `wp-config.php` の `ARTWS_SEC_CLIENT_IP_HEADER`（節 2）は入れない（入っていれば消す）。プロキシが無ければ `REMOTE_ADDR` が送信元で、偽れない。正しく数えているかは、8 の「無料診断の API」の 5 で確かめる。
- `wp-content/artws-security-feed/v1/` のファイルは、その URL でも nginx がそのまま返す（書き込み途中の一時ファイルも）。中身は公開しているフィードとその書きかけで、JP4WC も読まないので、そのままでよい。
- 後で Cloudflare のプロキシを戻すなら、Cache Rules で `/feed/v1/` をキャッシュさせる設定を作らない（応答の `no-store` が守られる）。節 2 の `ARTWS_SEC_CLIENT_IP_HEADER` の注意も読み直す。

## 6. WP-Cron を確実に走らせる

WP-Cron はサイトへのアクセスが無いと走らない。5-2 の `/feed/v1/` の取得は WordPress を読み込まないので、フィードを配っているだけでは取り込みが走らない。サーバーの cron で回すか、ホスティングが走らせていることを確かめる。

`wp cron event run --due-now` は、このプラグインの予定だけでなく、期限の来たサイトの予定（WordPress 本体・WooCommerce・ほかのプラグイン）を全部走らせる。`DISABLE_WP_CRON` もサイトのすべての予定に効く。

### 6-1. 自分でサーバーの cron を作る

cron を短い間隔で回せるサーバーでは、2 の `DISABLE_WP_CRON` と組で使ってよい。`DISABLE_WP_CRON` を入れてサーバーの cron を作らないと、サイトの予定がどれも走らない。

```cron
*/15 * * * * wp --path=/path/to/wordpress cron event run --due-now >/dev/null 2>&1
```

### 6-2. Pressable

何も設定しない。Pressable では `DISABLE_WP_CRON` が wp-config.php の外（Pressable 側）で最初から true になっていて、期限の来た予定は Pressable 側が走らせている。ドキュメントには書かれていないが、2026-10-26 に wc.artws.info で確かめた（`wp config get DISABLE_WP_CRON` は「not defined in the 'wp-config.php' file」、毎分の `action_scheduler_run_queue` が 1〜2 分前に走っていた）。

- `DISABLE_WP_CRON` を wp-config.php に書かない。すでに定義されている定数を define し直すと、PHP が警告を出す。
- `wp cron test` は「The DISABLE_WP_CRON constant is set to true」の Error になるが、Pressable ではそれが正常。
- 管理画面の「Update now」と、EOL の保存による manifest の書き直しは、Pressable 側の次の実行で走る。すぐ走らせるなら、SSH で 7 の WP-CLI のコマンドを使う。
- 下の確認で予定が走っていなかったときだけ、MyPressable の Site Tools > Cron Jobs > Create New で予備のジョブを作る（最短は Hourly）。コマンドは `wp --path=/srv/htdocs cron event run --due-now`。`/srv/htdocs` は、管理画面の Security Hub に出る Directory の `wp-content` より前の部分。

**確認**（WP-CLI。数分あけて 2 回）

```bash
wp cron event list --fields=hook,next_run_gmt,next_run_relative | grep -E 'action_scheduler_run_queue|artws_sec'
# → 毎分の action_scheduler_run_queue の next_run_gmt が、2 回目には先へ進んでいる。
#   artws_sec_* が now のまま残らない。残るなら予定が走っていない（Pressable のサポートに問い合わせ、上の予備のジョブを作る）
```

## 7. 初回の取り込み

次のどちらかで取り込む。

- 管理画面 > 設定 > Security Hub で「Update now」を押す（cron の次の実行で走る）。
- WP-CLI でその場で走らせる:

```bash
wp cron event run artws_sec_feed_update
```

**確認**（設定 > Security Hub）
- [ ] 最後の実行が成功で、plugin / theme / core の件数が 0 でない
- [ ] 除外したレコードが 2% 以下。超えて失敗した場合は除外例を見てから、閾値か検査を見直す（README「取り込み」）
- [ ] EOL（サポートが終わった最低の版。PHP / WordPress / WooCommerce）が今の方針に合っている（既定は PHP 8.2 / WordPress 6.7 / WooCommerce 10.2）

この取り込みで、無料診断が使う照合用のインデックスもできる。それまで `POST /scan` は 503 を返す。

## 8. 動作を確かめる

### 脆弱性フィード

```bash
dig +short wc.artws.info
# → 5-2 なら、Cloudflare の DNS の A レコードの値（Pressable の IP）と同じ。違えば、まだプロキシが入っている

curl -sI -H 'Accept-Encoding: gzip, deflate, br' https://wc.artws.info/feed/v1/vuln-plugins.json.gz
# → 200 で、Content-Encoding の行が無い（圧縮を受け付ける要求でも付かないことを確かめる）
#   Content-Type は application/gzip。5-2 なら Cache-Control: no-store と X-Content-Type-Options: nosniff
#   （custom-redirects.php が返した印）で、Pressable の x-ac が HIT でない
#   CDN を挟むときは、キャッシュから返っていない（Cloudflare なら cf-cache-status が HIT でない）

curl -s https://wc.artws.info/feed/v1/vuln-plugins.json.gz | shasum -a 256
curl -s https://wc.artws.info/feed/v1/manifest.json | jq -r '.files.plugin.sha256'
# → 2 つの値が一致する。CDN を挟むときは、取り込みの直後にも確かめる

curl -s https://wc.artws.info/feed/v1/manifest.json | jq '{version, stale}'
# → version が管理画面の Published version と同じで、stale が false

curl -s https://wc.artws.info/feed/ | head -3
# → 今までどおり RSS（<?xml …）が返る
```

### 無料診断の API

契約のサンプルで実際に 1 回登録し、読めることを確かめてから消す。リポジトリの直下で、1 から 4 までを同じターミナルで続けて実行する（3 は 1 で取った `TOKEN` を使う。別のターミナルや、`/tmp/artws-scan.json` が無い状態で 3 を実行すると、空のトークンで送って 401 になり、登録が残る）。

```bash
BASE=https://wc.artws.info/wp-json/artws-sec/v1

# 1. 登録と診断（200 で site_token と report が返る）。-4 は 5 で IPv4 のアドレスを使うため
curl -4 -s -X POST "$BASE/scan" -H 'Content-Type: application/json' \
  --data @tests/fixtures/security-feed/scan-request.json > /tmp/artws-scan.json
jq '{site_token, scan: .report.token, score: .report.score.total, error: .code}' /tmp/artws-scan.json

TOKEN=$(jq -r '.site_token // empty' /tmp/artws-scan.json)
SCAN=$(jq -r '.report.token // empty' /tmp/artws-scan.json)
[ -n "$TOKEN" ] && [ -n "$SCAN" ] || echo '!! site_token が無い。1 の error を見る（登録されていないので 2・3 は不要）'

# 2. Authorization ヘッダーがサーバーで落ちないか（200 なら OK、401 なら落ちている → 11 へ）
curl -s -o /dev/null -w '%{http_code}\n' -H "Authorization: Bearer $TOKEN" "$BASE/scan/$SCAN"
#    別のサイトの site_url を付けた要求を断るか（0.7.0 以降。401 なら OK、200 なら前の版が答えている）
curl -s -o /dev/null -w '%{http_code}\n' -H "Authorization: Bearer $TOKEN" "$BASE/scan/$SCAN?site_url=https%3A%2F%2Fstaging.example.jp"

# 3. 後片付け: テストの登録を消す。
#    先に別のサイトの site_url の本文で送り、断られる（401）ことを確かめる（0.7.0 以降。DELETE の本文が
#    PHP まで届いていることも分かる）。204 なら登録はここで消えていて、次の要求は 401 になる（応答のファイルは手で消す）。
#    2 の site_url 付きの GET（2 本目の curl）も 200 なら、前の版が答えている。2 本目の curl が 401 なのにここが 204 なら、
#    DELETE の本文が PHP まで届いていない（途中の層が落としている）。そのままでは JP4WC 3.2.0 の照合が効かないので、3.2.0 のタグを止めて調べる。
#    次にサンプルの site_url（https://example.jp）の本文で送る（204）。204 のときだけ応答のファイル（トークン入り）を消す
if [ -n "$TOKEN" ]; then
  curl -s -o /dev/null -w '%{http_code}\n' -X DELETE -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
    --data '{"schema_version":1,"site_url":"https://staging.example.jp"}' "$BASE/site"
  CODE=$(curl -s -o /dev/null -w '%{http_code}' -X DELETE -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
    --data @tests/fixtures/security-feed/site-delete-request.json "$BASE/site")
  echo "$CODE"
  [ "$CODE" = 204 ] && rm /tmp/artws-scan.json
else
  echo '!! TOKEN が空。API では消せないので、下の「テストの登録が消せなかったとき」へ'
fi

# 4. http の要求を受け付けないか（403、または https へのリダイレクト）
curl -s -o /dev/null -w '%{http_code}\n' -X POST http://wc.artws.info/wp-json/artws-sec/v1/scan
```

初めて入れたときと、プロキシの有無を変えたときは、1 の要求が本当の送信元 IP で数えられたかも確かめる。1 から 1 時間以内に、サーバーの WP-CLI で実行する。

```bash
# 5. <手元の IPv4> は 1 を送った手元のグローバル IPv4 アドレス
KEY=$(wp eval "echo Artws_Sec_Rate_Limiter::key( 'ip', '<手元の IPv4>' );")
wp db query "SELECT hits FROM $(wp db prefix)artws_sec_limits WHERE limit_key = '$KEY'"
# → 1 行出る。出なければ REMOTE_ADDR が送信元になっていない（プロキシが残っている、
#   ARTWS_SEC_CLIENT_IP_HEADER が入っている、など）
```

1 が失敗したときは `error`（`code`）を見る。主なものは次のとおり（ほかは 11）。
- `artws_sec_unavailable`（503）: 7 の取り込みがまだ。
- `artws_sec_https_required`（403）: 2 の HTTPS の設定。
- `rest_…` で始まる 401 / 403: ログインしていない REST の要求を、別のプラグインが止めている。

この手順でサンプルを 1 回送ると、送信元 IP の枠（1 時間 20 回）を 1 回使う。

#### テストの登録が消せなかったとき

API で登録を消せるのは、その登録のトークンを持つ要求だけ（契約どおり）。トークンを失ったら（3 が 401、`TOKEN` が空、`/tmp/artws-scan.json` が無い）、本番のサーバーの WP-CLI で消す。放っておいても、180 日後の日次の削除で消える。ただしそれまでは、管理画面の集計・一覧・CSV にテストの分が入り続ける。

wc.artws.info に SSH で入って実行する（入り方は「1. 事前に用意するもの」の「あると楽なもの」）。手元の wp-env の `wp` は、本番に届かない。

```bash
wp option get home
# → https://wc.artws.info（本番に入っていることを確かめる）

wp db query "SELECT id, site_url, FROM_UNIXTIME(created_at) AS created FROM $(wp db prefix)artws_sec_sites WHERE site_url = 'https://example.jp'"
# → サンプルの site_url（https://example.jp）の登録。created が 1 を実行した時刻（DB のタイムゾーン）の行を選ぶ
#   何も出なければ、もう消えている（ここで終わり）

wp eval 'var_export( Artws_Sec_Site_Store::delete_site( <id> ) );'
# <id> は上の id。診断 → 登録 → 診断の順に消し、true を返す
# 該当の行が無くても true を返すので、消えたかは次の行で確かめる

wp db query "SELECT COUNT(*) FROM $(wp db prefix)artws_sec_sites WHERE id = <id>"
# → 0
```

### データベース

```bash
wp db query "SHOW INDEX FROM $(wp db prefix)artws_sec_sites WHERE Key_name = 'site_key'"
# → Non_unique が 1（同じ URL の登録をいくつでも持てる）
```

### 管理画面

設定 > Security Hub を開く。

- [ ] Sites タブ（既定）に、登録サイト数・版の表・帯の表と登録の一覧が出る（まだ登録が無ければ「0 sites」と「No registrations found.」）。読み出しのエラーの表示が出ていない
- [ ] Plugins タブに上位のプラグインが出る。Feed タブに今までの取り込みの結果と EOL が出る
- [ ] 「Download CSV」で CSV がダウンロードできる。確かめたら、その CSV はすぐに削除する（利用規約 第6条第6項）

## 9. 公開する前に

JP4WC の無料診断（#260）を出す前に、wc.artws.info にプライバシーポリシーと利用規約を載せる（Epic #256 の未決事項）。少なくとも次のことを書く。

- [ ] **保存する項目**:
  - サイトの URL
  - WordPress / WooCommerce / PHP / JP4WC の版
  - インストールしているプラグインとテーマ（slug・版・有効か）
  - セキュリティチェックの結果（pass / fail / unknown だけ。設定値は受け取らない）
  - 同意があるときだけ、売上と注文数の帯（実額ではない）
  - 同意文の版
  - 作ったレポート
- [ ] **保存期間**: 診断は 180 日。180 日診断の無い登録は消える。
- [ ] **削除の方法**: JP4WC の「診断データを削除」で、その登録と診断がすぐ消える。
- [ ] **トークンを失った場合**: 古い登録の診断は API では消せず、保存期間で消える。問い合わせで削除を受けるなら、その手順と、サイトの持ち主であることの確かめ方を書く（同じ URL の登録には、開発環境など他人のものも含まれうる）。
- [ ] **IP アドレス**: レート制限のために、IP アドレスそのものではなく鍵付きのハッシュを持つ。制限の時間（1 時間）が終わったものは、毎日の削除で消える。
- [ ] **データベースのバックアップ**: バックアップを取っている場合、その中の診断が 180 日より長く残りうる。バックアップの保存期間も合わせて書く。
- [ ] **脆弱性データの出典**: Wordfence Intelligence（README「Wordfence Intelligence の利用規約」）。

## 10. 更新するとき

1. 3 で ZIP を作り、4 の「現在のものをアップロードしたもので置き換える」でアップロードする（無効化は要らない）。
2. ZIP の置き換えでは有効化フックが走らない。表の更新は次の要求の `init` で自動で行われる。
3. 下の表で、更新元の版に当てはまる作業をする。
4. `wp option get artws_sec_db_version` と、管理画面の取り込みの結果を確かめる。
5. 前回の反映から `hosting/pressable/custom-redirects.php` が変わっていたら、5-2 の 2 で置き直す（ZIP には入らない）。

| 更新元の版 | 追加の作業 |
|---|---|
| 0.2.x 以前 → 0.3.0 以降 | 7 の取り込みを 1 回走らせて照合用のインデックスを作る（それまで `POST /scan` は 503）。8 の「無料診断の API」を確かめる |
| 0.3.x → 0.4.0 以降 | `artws_sec_db_version` が `2` になったことと、8 の「データベース」を確かめる。0.3.x で登録したサイトのトークンはそのまま使える。ただし移行の直前 1 時間に診断したサイトは、移行の直後にもう 1 回診断できる（一度きり） |
| 0.4.0 → 0.4.1 以降 | 追加の作業なし。下の「0.4.1 に更新したとき」で、同意の版 2026-11 の要求が Web から受け付けられることを確かめる。**同意の版 2026-11 を送る JP4WC（#298、2026-11-05 リリース）より前、2026-11-04 までに反映する。** 反映前にその JP4WC を出すと、同意し直した利用者の診断がすべて 400（`artws_sec_unknown_consent_version`）になり、画面には「最新版に更新して再試行」と出る（すでに最新版なので直せない）。2026-10 を送る JP4WC 3.0.0 は、0.4.0 でも 0.4.1 でも診断できる。その JP4WC を出した後は 0.4.0 以前に戻さず、3.0.0 が使われている間は `2026-10` を外さない |
| 0.4.1 → 0.5.0 以降 | 追加の作業なし（表の変更もない）。チェック A-06（著者 ID からユーザー名を割り出せる）の文言を足した版。**A-06 を送る JP4WC 3.1.0 のタグより前に反映する。** 反映前にその JP4WC を出すと、A-06 が fail のストアの報告には A-06 が載らず、セキュリティタブの比較で「タブのチェックだけが見つけた項目」に出る（診断そのものは動く）。反映したかは、プラグインの一覧の版か `wp eval 'var_export( isset( Artws_Sec_Report_Builder::CHECKS["A-06"] ) );'` が `true` になることで確かめる |
| 0.5.0 → 0.6.0 以降 | 追加の作業なし（表の変更もない）。管理画面に集計・プラグイン上位 30・登録の一覧・CSV を足した版（#296）。8 の「管理画面」を確かめる。JP4WC のリリースとは関係しないので、いつ反映してもよい（0.4.1 から直接 0.6.0 にするときは、上の 0.5.0 の行も当てはまる） |
| 0.6.0 → 0.7.0 以降 | 追加の作業なし（表の変更もない）。`DELETE /site` の本文と `GET /scan/{token}` のクエリの `site_url` を、トークンの発行先のサイトと照合する版（#329）。8 の「無料診断の API」の 2・3 で、別のサイトの `site_url` が 401 になることを確かめる。**`site_url` を送る JP4WC 3.2.0 のタグより前に反映する。** 先に JP4WC を出しても削除は動く（前の版は本文を読まない）が、URL 置換で作ったステージングが本番のトークンで送る削除を断れない。本文の無い削除（JP4WC 3.1.x 以前）は今までどおり受け付ける |
| 0.7.0 → 0.8.0 以降 | 追加の作業なし（表の変更もない）。同じ slug の別製品（UpdraftPlus の updraftplus.com 版）の範囲を書き換えて配る版（#395）。JP4WC のリリースとは関係しないので、いつ反映してもよい（配布済みの JP4WC にそのまま効く）。反映したら下の「0.8.0 に更新したとき」を行う |
| 0.8.0 → 0.9.0 以降 | 追加の作業なし（表の変更もない）。プラグインの脆弱性ファイルに、登録表のエディションの表示名と版の先頭の数字（`editions`）を載せる版（#395 の段階 2）。JP4WC 3.4.2 は、これを読んで通知とセキュリティタブにエディションの名前を出す。先に JP4WC 3.4.2 を出しても、名前が出ないだけで壊れない（3.4.1 以前は `editions` を読まない）。0.7.0 から直接 0.9.0 にするときは、上の 0.8.0 の行も当てはまる。反映したら下の「0.9.0 に更新したとき」を行う |

### 0.9.0 に更新したとき

1. 管理画面（設定 > Security Hub > Feed）の「Update now」で取り込み直す（次の日次の実行を待ってもよい）。0.7.0 から直接上げたときは、続けて下の「0.8.0 に更新したとき」の 2〜5 も行う。
2. 配っているプラグインのファイルに `editions` があり、`vulnerabilities` より前にあることを、手元から確かめる。テーマとコアのファイルには無い（登録表はプラグインだけ）。

   ```bash
   curl -s https://wc.artws.info/feed/v1/vuln-plugins.json.gz | gunzip | jq -c '.editions'
   curl -s https://wc.artws.info/feed/v1/vuln-plugins.json.gz | gunzip | jq -c 'keys_unsorted'
   ```

   1 行目が `{"updraftplus":{"wporg":{"label":"UpdraftPlus (WordPress.org)","major":[1]},"vendor":{"label":"UpdraftPlus (updraftplus.com / Premium)","major":[2]}}}`、2 行目で `editions` が `vulnerabilities` の前にあればよい。
3. JP4WC 3.4.2 の店舗で、UpdraftPlus に脆弱性が見つかっているとき（2.26.15.N 以前など）、セキュリティタブの「再チェック」の後に、その行に「Edition: UpdraftPlus (updraftplus.com / Premium)」（日本語の画面では「エディション: …」）が出ることを見る。閉じた通知は、名前が増えただけでは出直さない。

### 0.8.0 に更新したとき

1. 管理画面（設定 > Security Hub > Feed）の「Update now」で取り込み直す（次の日次の実行を待ってもよい。それまでは書き換える前のフィードが配られる）。
2. 最後の実行の件数に「Edition ranges rewritten: N / left as Wordfence wrote them: M」が出ることを確かめる。2026-12-08 のフィードでは、`updraftplus` の 35 件（V3 の software の要素の数）がすべて書き換えの対象になる（そのまま配る数は 0 の見込み。書き換えると 2 つのエディションに分かれるものがあり、37 件になる）。M が 0 でなければ「Edition examples left as they are」の理由を見る。
3. 配っているフィードの `updraftplus` を、手元から確かめる。2.x の範囲の上限が 3 つの数字のリリース（`2.26.16` など）になり、`edition` が付いていればよい。

   ```bash
   curl -s https://wc.artws.info/feed/v1/vuln-plugins.json.gz | gunzip \
     | jq -c '.vulnerabilities.updraftplus[] | [.id[0:8], .software.edition, [.affected_versions[] | "\(.from_version)..\(.to_version)\(if .to_inclusive then "]" else ")" end)"], .patched_versions]'
   ```

4. UpdraftPlus 2.x を使う店舗で、JP4WC のセキュリティタブの「再チェック」を押す（クライアントは次の日次の同期でも新しいフィードを取る）。UpdraftPlus の行の件数が、版によって次のように変わることを見る。2026-12-11 に、反映前（12-10）と反映後のフィードを比べた結果。
   - 2.26.15.N で N が 1 以上（修正前の Premium）: 0 件 → 7 件。これまで見逃していた分が出る
   - 2.26.15.0: 6 件 → 7 件（9baaa0d8 が加わる）
   - 2.26.8.N で N が 26 未満（修正済み）: 8 件 → 7 件（66944a3c の誤検知が消える）
   - 2.23.2.N: 2e329432 が加わる
   - 2.26.16.N（修正済み）と WordPress.org 版の 1.x: 変わらない

   #395 で報告された 2.26.16.0 の 5 件の誤検知は、0.8.0 では変わらない。Wordfence が 2026-12-08 に範囲を `2.0.0 - 2.26.15.0` に直したので、0.7.0 の日次の取り込みで、反映より前に消えている（12-10 のフィードで 0 件）。
5. まだ脆弱な UpdraftPlus 2.x（2.26.15.N 以前）を使う店舗では、修正版の表示が `2.26.16` に変わるので、閉じた通知が 1 回だけ出直す（通知の内容が変わったため。意図どおり）。

### 0.4.1 に更新したとき

Web の PHP（REST）が同意の版 2026-11 を受け付けるかを、手元から確かめる。`wp eval` は CLI の PHP で動くので、Web が新しいコードで答えているかは分からない。

要求には無効なトークン（`Bearer x`）を付ける。サーバーは同意の版を含む本文をトークンより先に確かめるので、受け付けた版は 401（`artws_sec_unauthorized`）、知らない版は 400（`artws_sec_unknown_consent_version`）になる。どちらも何も登録せず、送信元 IP の枠も使わない（400 と 401 は数えない）。`tests/fixtures/` はサーバーには無いので、手元のリポジトリの直下で実行する。

```bash
BASE=https://wc.artws.info/wp-json/artws-sec/v1
for v in 2026-10 2026-11 2027-04; do
  printf '%s: ' "$v"
  jq -c --arg v "$v" '.consent_version = $v' tests/fixtures/security-feed/scan-request.json \
    | curl -4 -s -X POST "$BASE/scan" -H 'Content-Type: application/json' -H 'Authorization: Bearer x' --data @- \
    | jq -r .code
done
```

次のように出れば 0.4.1 が答えている。

```text
2026-10: artws_sec_unauthorized
2026-11: artws_sec_unauthorized
2027-04: artws_sec_unknown_consent_version
```

- 2026-11 が `artws_sec_unknown_consent_version`: 0.4.0 のコードが答えている。プラグインの一覧で版を確かめ、4 の置き換えをやり直す。
- 2027-04 も `artws_sec_unauthorized`: トークンが本文より先に確かめられているか、`artws_sec_consent_versions` フィルタが 2027-04 を足している。この方法では確かめられない。
- どれも `artws_sec_invalid_request`: 本文が空か壊れている。手元のリポジトリの直下で実行したかを確かめる。

サーバーの WP-CLI でも確かめるなら（任意）、wc.artws.info の SSH Username で入る（Username はサイトごと）。`wp option get home` が `https://wc.artws.info` であることを確かめてから実行すると、`2026-10` と `2026-11` が出る。

```bash
wp eval 'var_export( Artws_Sec_Scan_Request::consent_versions() );'
```

## 11. 困ったとき

| 症状 | 原因と対処 |
|---|---|
| `/feed/v1/manifest.json` が 404（サイトの 404 ページ） | `/feed/v1/` の Alias（5-1）か `custom-redirects.php`（5-2）が無い。ファイルが `ARTWS_SEC_FEED_DIR` にあるかも確かめる |
| `/feed/v1/` が 404 で、サイトの 404 ページではない短い応答 | Pressable の Light Weight 404s がオンで、PHP まで届いていない（5-2 の 1） |
| `custom-redirects.php` を置いたら、サイト全体が 500 か真っ白 | ファイルの構文の誤り（貼り付けの誤りなど）。SFTP で元に戻し、`php -l` で確かめてから置き直す |
| JP4WC が「does not match the sha256 of the manifest」で取り込まない | gz に `Content-Encoding` が付いているか（8 の 2 つ目の curl）、CDN が古い gz を返している。CDN を挟むなら、5 のとおり `/feed/v1/` をキャッシュさせない。すぐ直すなら CDN のキャッシュを消す |
| `POST /scan` がすべて 503（`artws_sec_unavailable`） | 照合用のインデックスが無いか読めない。7 の取り込みを走らせる。取り込みが失敗し続けているなら、管理画面の結果を見る |
| すべての要求が 403（`artws_sec_https_required`） | WordPress が https と認識していない。2 のプロキシの設定（`$_SERVER['HTTPS']`） |
| 正しいトークンでも GET が 401 | `Authorization` ヘッダーが PHP に届いていない。Apache の CGI / FastCGI なら、WordPress 標準の `.htaccess` の `RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]` があるか確かめる。`Authorization: Bearer` を自分の認証（JWT など）として読むプラグインも外す |
| 多くのサイトがすぐ 429 になる | CDN・プロキシの背後で、全サイトが 1 つの送信元として数えられている。2 の `ARTWS_SEC_CLIENT_IP_HEADER` を入れる。wc.artws.info（プロキシを置かない）で起きたら、8 の `dig` で Cloudflare のプロキシが戻っていないか確かめる |
| `rest_` で始まる 401 / 403 | ログインしていない REST の要求を止めるセキュリティプラグイン。`artws-sec/v1` を除外する |
| 管理画面に stale と出る | 最後の成功から 48 時間を超えた。取得の失敗は 1 時間後に 3 回まで自動で再試行する。続くなら管理画面のエラーを見る |
| Wordfence 側の整理で件数が減り、取り込みが失敗した | 管理画面の「Allow fewer records on the next update」で、次の 1 回だけ件数の検査を外す |
| `artws_sec_db_version` が古いまま | 表の作成・変更の権限が無いか、移行が失敗している。権限を確かめる。次の要求で自動でやり直す |
| SSH で `wp eval` が何も出さない、`wp option get artws_sec_db_version` が「Does it exist?」になる | SSH で別のサイトに入っていないかを `wp option get home` で確かめる。MyPressable の SSH Username はサイトごとにある |

### 止める・消す

- **無効化**:
  - cron の予定を外す。
  - フィードを stale にする。ファイルは配信され続けるが、もう更新されない。
  - 診断のデータは残る。
- **削除（プラグインの削除）**:
  - 無料診断の表 4 つと `artws_sec_db_version` を消す。
  - 脆弱性フィード（S1 の設定と配信ファイル）は残る。
