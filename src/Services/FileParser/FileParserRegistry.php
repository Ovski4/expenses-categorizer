<?php

namespace App\Services\FileParser;

class FileParserRegistry
{
    /**
     * @var array<int, AbstractFileParser>
     */
    private $fileParsers;

    public function __construct()
    {
        $this->fileParsers = [];
    }

    public function addFileParser(AbstractFileParser $fileParser): self
    {
        $this->fileParsers[] = $fileParser;

        return $this;
    }

    public function getFileParser(string $name): ?AbstractFileParser
    {
        foreach ($this->fileParsers as $fileParser) {
            if ($fileParser->getName() === $name) {
                return $fileParser;
            }
        }

        return null;
    }

    /**
     * @return array<int, AbstractFileParser>
     */
    public function getFileParsers(): array
    {
        return $this->fileParsers;
    }
}
