# VOICEVOX CORE 0.17.3 対応記録

## 目的

VOICEVOX CORE 0.17.3 への対応内容と、その後の実測検証の結果をまとめて記録する。0.17.0／0.17.1 の対応は事前に計画書（[`voicevox-core-0.17.0-migration-plan.md`](voicevox-core-0.17.0-migration-plan.md)、[`voicevox-core-0.17.1-migration-plan.md`](voicevox-core-0.17.1-migration-plan.md)）を作ってから作業したが、0.17.3 は計画書なしで対応したため、変更点・対応PR・検証結果を本書に残す。

対象は `voicevox_core` のタグ `0.17.3`（2027-01-01 リリース）。0.17.2 分は C API ヘッダーの差分がコメントのみでコード変更不要だったため、0.17.3 とまとめて対応した。

## 0.17.3 の変更点

既存 C API に破壊的変更はなく、新規追加のみ。

| 項目 | 内容 | PHP側への影響 |
| --- | --- | --- |
| ストリーミング音声合成 | `VoicevoxSynthesisStream`、`VoicevoxStreamingSynthesisOptions`（`start_offset` / `segment_length` / `enable_interrogative_upspeak`、デフォルト 0.0 / 0.3 / true）、`voicevox_synthesizer_streaming_synthesis`、`voicevox_synthesis_stream_next`（最初は44バイトのWAVヘッダー、以降は s16le 波形、終端は `output_chunk` が NULL）、`voicevox_synthesis_stream_delete` を追加 | `Synthesizer::streamingSynthesis()` と `SynthesisStream`（`next()` / `chunks()`）を追加 |
| VVMサンプリングレート取得 | `voicevox_voice_model_file_sampling_rate` を追加 | `VoiceModelFile::samplingRate()` を追加 |
| 結果コード | `VOICEVOX_RESULT_START_OFFSET_OUT_OF_BOUNDS_ERROR = 39`、`VOICEVOX_RESULT_SEGMENT_LENGTH_TOO_SHORT_ERROR = 40` を追加 | 結果コード enum に 39／40 を追加 |
| 新形式VVM | `vvm_format_version=3`（voicevox_vvm 0.18.0 の s1.vvm）が利用可能に。0.17.2 では使うとパニックしていた | コード変更なし（JSON素通り）。併用条件は検証結果を参照 |
| 歌唱まわり | `FrameAudioQuery.tension`（張り、デフォルト 0.0）、`FramePhoneme.seeding`（決定論化）、48kHz歌唱が使える | コード変更なし（JSON素通り）。実測は検証結果を参照 |
| モーラ表記 | 19種類＋別表記24種類追加され、ENGINE／エディタとほぼ揃った | 変更不要 |

新規シンボルを使うため、対応ランタイムの下限は 0.17.3 になった。

## 対応PRとリリース

- voicevox-core-php PR #19: ストリーミング一式＋`samplingRate()`＋結果コード39/40、FFIヘッダーを0.17.3へ更新、CIピンを core 0.17.3 へ。ローカルの実ランタイムで、連結したストリーム長が通常合成と一致すること、開始オフセット／セグメント長のエラーが結果コード39/40になることを確認済み。
- voicevox-core-php 0.17.3 リリース済み。README の日本語版（`README_jp.md`）への追随は PR #20。
- laravel-voicevox PR #64: CIピン core 0.17.3。PR #65: `TalkAudioQuery::stream()` をネイティブの `streaming_synthesis` へ置き換え（24kHzでは従来の自前実装とバイト同一、リサンプリング時は公式エンジンと一致し、24kHz未満のヘッダーサイズ宣言の不具合も解消。エラーは `VoicevoxException` 39/40 でコントローラは400、core制約 `^0.17.3`）。
- mintlify-docs PR #1671: jp/en の voicevox-core-php ページを更新（要件0.17.3以上、onnxruntime バージョン指定、アップグレード前の `~/.local/voicevox_core` 削除の注意、`samplingRate()`／`streamingSynthesis()` の説明）。

CIピンの現状（2027-01-02 確認）: voicevox-core-php、laravel-voicevox とも core 0.17.3／モデル 0.18.0。

## 実測検証（2027-01-02）

core 0.17.3 ランタイムと voicevox_vvm 0.18.0 の `s0.vvm`／`s1.vvm` で実測した。楽譜は休符10＋「ら」47フレーム×2＋休符10（計114フレーム、約1.22秒）、教師スタイル6000（波音リツ sing）でクエリ生成。

### s1.vvm と旧 s0.vvm の併用

- s1.vvm（0.18.0、`samplingRate()` = 48000）と s0.vvm（0.18.0、24000）は同一 Synthesizer に両方読み込め、歌唱合成（6000）も frame_decode 合成（3003）も成功した。
- s1.vvm と旧 s0.vvm（0.17.1までのもの）は併用できない。旧 s0 には sing スタイル6000が含まれ s1 側と重複するため、読み込みが結果コード26（同じIDのスタイルを読むことはできません）で失敗する。組み合わせは 0.18.0 同士が必須。
- モデルを 0.18.0 に上げると s0.vvm は sing スタイル6000を含まなくなる（教師は s1 側）。上げる場合は s0／s1 をセットで上げる必要がある。

### tension

- `createSingFrameAudioQuery` の出力に `tension` が含まれる。スカラーではなくフレームごとの配列（既定は全て 0.0）。スカラーを入れると結果コード33（無効な FrameAudioQuery）。
- 全フレームを -1.0／0.5／1.0／2.0 にした合成はすべて成功し、出力長・レートは不変。波形は変わる（0 と 1 の比較でサンプルの99.6%が異なる）。範囲外とみられる -1.0 や 2.0 でもエラーにはならなかった。
- tension が効くのは s1 側のスタイルのみ。ずんだもんのスタイル3003（s0）では -1〜+2 と ramp のどれにしても出力がバイト単位で完全に同一だった。
- 聴感評価（2027-01-02、s1 スタイル6000・48kHzで -1／0／+1／+2／ramp の聴き比べ）: 微妙に違うが分かりにくい。

### seeding

- `phonemes[]` の各要素に `seeding: {seed, offset}` が入る。クエリ生成のたびに seed はランダム値になる。整数を直接入れると結果コード33。
- 全 phoneme の seeding を `{seed: 42, offset: 0}` に固定して同一クエリで2回合成しても、出力はバイト一致しなかった（サンプルの99.5%が異なる）。既定クエリの繰り返しでも同様。
- 少なくともこの経路（frameSynthesis、CPU）では seeding 固定だけでは決定論的な再現は得られなかった。効く条件（offset の使い方、f0／volume 生成側との関係等）は未切り分け。

### 48kHz歌唱

- 生成クエリの `outputSamplingRate` は既定で 48000。s1（6000）の合成結果は 48kHz・モノラルで、フレーム数と整合する。リサンプリングなしで通っている。
- `outputSamplingRate: 24000` を明示するとダウンサンプルされる。
- 注意: s0 の frame_decode スタイル（3003）に既定クエリ（48000）を渡すと、24kHzモデルの出力が 48kHz にアップサンプリングされて返る。s0 側で使う場合は `outputSamplingRate: 24000` の明示が必要。

### 小夜/SAYO（6001）の所見

- 公式アプリ（Mac）で確認した所見（2027-01-02）: 新しい小夜/SAYO（6001）はしっかりしたボーカルの歌声になり、ピッチがずれた音声にならないため使いやすいかもしれない。公式アプリはソングとハミングに分かれており、ソングのほうが歌向き。

## 残る未切り分け

- seeding が決定論化に効く条件。次に試すなら公式エンジン／エディタ側の生成手順と突き合わせる。
- laravel-voicevox 側の `SongAudioQuery` 型注釈に `tension` がない件。JSON素通りは core-php 側で確認済みのため、型注釈の追随は任意。
- mintlify-docs jp/en 概要ページへの組み合わせ注意（s1／s0 は 0.18.0 同士必須、48kHz既定、tension／seeding の素通りと再現性の注意）の Note 追加は差分案を用意済みで、PR作成は未実施。
