<?php

declare(strict_types=1);

namespace Revolution\Voicevox\Core;

use FFI;
use FFI\CData;
use Generator;
use Revolution\Voicevox\Core\Enums\VoicevoxResultCode;

/**
 * ストリーミング音声合成のストリーム。
 *
 * 最初の要素は44バイトのWAVヘッダーで、2番目以降がs16le形式の音声波形。
 * 要素が要求されるまで音声合成は行われない。
 */
final class SynthesisStream
{
    private function __construct(
        private readonly CData $handle,
        private readonly FFI $ffi,
        private readonly Synthesizer $synthesizer,
    ) {}

    /**
     * 既存のポインターからインスタンスを生成する（内部用）。
     *
     * @internal
     */
    public static function fromPtr(CData $handle, FFI $ffi, Synthesizer $synthesizer): self
    {
        return new self($handle, $ffi, $synthesizer);
    }

    /**
     * 次の要素を返す。終端に達した場合はnullを返す。
     *
     * 終端に達した後は、何度呼んでもnullを返す。
     */
    public function next(): ?string
    {
        $chunkLength = $this->ffi->new('uintptr_t');
        $chunkPtr = $this->ffi->new('uint8_t*');
        $result = $this->ffi->voicevox_synthesis_stream_next(
            $this->handle,
            FFI::addr($chunkLength),
            FFI::addr($chunkPtr),
        );

        VoicevoxResultCode::check($result, $this->ffi);

        if (FFI::isNull($chunkPtr)) {
            return null;
        }

        if ((int) $chunkLength->cdata === 0) {
            return '';
        }

        try {
            return FFI::string($chunkPtr, (int) $chunkLength->cdata);
        } finally {
            $this->ffi->voicevox_bytes_free($chunkPtr);
        }
    }

    /**
     * 終端までの全要素を順に生成する。
     *
     * @return Generator<int, string>
     */
    public function chunks(): Generator
    {
        while (($chunk = $this->next()) !== null) {
            yield $chunk;
        }
    }

    public function __destruct()
    {
        $this->ffi->voicevox_synthesis_stream_delete($this->handle);
    }
}
