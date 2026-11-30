<?php

namespace App\JobSources;

/**
 * Reads the data a Next.js (App Router) page embeds for React as
 * `self.__next_f.push([1, "…"])` script chunks, the "flight" payload.
 * Sites like justjoin.it put their full job objects there.
 */
final class NextFlight
{
    private function __construct(private readonly string $payload) {}

    public static function fromHtml(string $html): self
    {
        preg_match_all('/self\.__next_f\.push\((\[.*?\])\)<\/script>/s', $html, $matches);

        $payload = '';

        foreach ($matches[1] as $chunk) {
            $decoded = json_decode($chunk, true);

            if (is_array($decoded) && is_string($decoded[1] ?? null)) {
                $payload .= $decoded[1];
            }
        }

        return new self($payload);
    }

    public function payload(): string
    {
        return $this->payload;
    }

    /**
     * Every JSON value that follows `"$key":` in the payload and decodes cleanly.
     *
     * @return list<mixed>
     */
    public function valuesOf(string $key): array
    {
        $needle = '"'.$key.'":';
        $values = [];
        $offset = 0;

        while (($position = strpos($this->payload, $needle, $offset)) !== false) {
            $start = $position + strlen($needle);
            $offset = $start;
            $json = $this->jsonAt($start);

            if ($json === null) {
                continue;
            }

            $value = json_decode($json, true);

            if ($value !== null) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /**
     * Resolve a "$b2"-style reference to a text row (`b2:T<hex byte length>,<text>`).
     * Long strings such as offer descriptions are stored this way.
     */
    public function text(string $reference): ?string
    {
        if (! str_starts_with($reference, '$')) {
            return $reference;
        }

        $id = preg_quote(substr($reference, 1), '/');

        if (! preg_match('/(?:^|\n)'.$id.':T([0-9a-f]+),/', $this->payload, $match, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $start = $match[0][1] + strlen($match[0][0]);

        return substr($this->payload, $start, hexdec($match[1][0]));
    }

    /** The complete JSON object or array starting at $start, or null if there isn't one. */
    private function jsonAt(int $start): ?string
    {
        $open = $this->payload[$start] ?? '';

        if ($open !== '{' && $open !== '[') {
            return null;
        }

        $depth = 0;
        $inString = false;
        $length = strlen($this->payload);

        for ($i = $start; $i < $length; $i++) {
            $char = $this->payload[$i];

            if ($inString) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($char === '"') {
                $inString = true;
            } elseif ($char === '{' || $char === '[') {
                $depth++;
            } elseif ($char === '}' || $char === ']') {
                $depth--;

                if ($depth === 0) {
                    return substr($this->payload, $start, $i - $start + 1);
                }
            }
        }

        return null;
    }
}
