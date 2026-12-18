# Rag/Loaders

Read a file type into a `Rag\Document`. Each loader implements `Contracts\DocumentLoaderInterface`:

```php
public function supports(string $path): bool;   // by file extension
public function load(string $path): Document;   // throws DocumentLoadException
```

`KnowledgeBase` asks each loader in order and uses the **first** one that supports the file.

| File | Reads | Notes |
|---|---|---|
| `TextLoader.php` | `.txt`, `.text`, `.md`, `.markdown` | Removes the UTF-8 BOM, converts old Windows (CP1252) files to UTF-8, normalizes line endings. Markdown is kept as is (titles help the chunker). |
| `JsonLoader.php` | `.json` | Turns JSON into `key: value` lines (see below). |
| `PdfLoader.php` | `.pdf` (opt-in) | Text PDFs, one paragraph per page. Uses a `PdfExtractorInterface` (below). |
| `PdfParserExtractor.php` | – | PDF text in pure PHP with `smalot/pdfparser` |
| `PdftotextExtractor.php` | – | PDF text with the `pdftotext` program (poppler) |

## How JSON becomes text

```json
[
  {"nom": "Runner X", "prix": "89 €", "tailles": [43, 44], "stock": {"paris": true}},
  {"nom": "City Classic", "prix": "120 €"}
]
```

becomes

```
nom: Runner X
prix: 89 €
tailles: 43, 44
stock.paris: yes

nom: City Classic
prix: 120 €
```

- Each item of a top-level list becomes **one paragraph**, so a product or a FAQ entry stays together.
- Nested keys are joined with a dot. Lists of plain values are joined with commas.
- `true` / `false` become `yes` / `no`; `null` values are skipped.

## Add a file type

```php
use Juksgraphic\ChatBot\Contracts\DocumentLoaderInterface;
use Juksgraphic\ChatBot\Rag\Document;

final class CsvLoader implements DocumentLoaderInterface
{
    public function supports(string $path): bool
    {
        return str_ends_with(strtolower($path), '.csv');
    }

    public function load(string $path): Document
    {
        $rows = array_map(str_getcsv(...), file($path, FILE_IGNORE_NEW_LINES));
        $header = array_shift($rows);
        $lines = array_map(fn ($row) => implode("\n", array_map(
            fn ($key, $value) => "{$key}: {$value}", $header, $row)), $rows);

        return new Document(basename($path), implode("\n\n", $lines));
    }
}

new KnowledgeBase([new TextLoader, new JsonLoader, new CsvLoader]);
```

Use it with `$chatBot->addLoader(new CsvLoader)` before adding `.csv` files.

## PDF files (PdfLoader)

`PdfLoader` is **not** a default loader (a PDF needs an extra tool). Add it first:

```php
$chatBot = new ChatBot($model, BaseUrl::Cerebras, $client);   // no PDF in the constructor
$chatBot->addLoader(new PdfLoader)->addFile(__DIR__.'/docs');   // now .pdf files are read too
```

It needs **one** of these, picked in this order:

| Extractor | Install | Notes |
|---|---|---|
| `PdfParserExtractor` | `composer require smalot/pdfparser` | pure PHP, works everywhere |
| `PdftotextExtractor` | `apt install poppler-utils` / `brew install poppler` | faster, better layout; run without a shell (no injection) |

Force one with `new PdfLoader(new PdftotextExtractor('/usr/bin/pdftotext'))`.
Without any, reading a PDF throws `DocumentLoadException` with the install command.

- Pages become paragraphs (blank line), so the chunker keeps them apart.
- Spaces, non-breaking spaces and control characters are cleaned (`PdfLoader::clean()`).
- **Scanned PDFs** are images: no text is found and a `DocumentLoadException` asks for OCR.
- Word files (`.docx`) are not supported: save them as PDF or text.
