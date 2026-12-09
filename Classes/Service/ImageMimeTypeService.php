<?php

declare(strict_types=1);

namespace AutoDudes\AiSuite\Service;

use AutoDudes\AiSuite\Events\ModifySupportedImageMimeTypesEvent;
use Psr\EventDispatcher\EventDispatcherInterface;

class ImageMimeTypeService
{
    /** @var null|list<string> */
    private ?array $supportedMimeTypes = null;

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {}

    /**
     * @return list<string>
     */
    public function getSupportedImageMimeTypes(): array
    {
        if (null === $this->supportedMimeTypes) {
            $event = new ModifySupportedImageMimeTypesEvent(MetadataService::SUPPORTED_IMAGE_MIME_TYPES);
            $this->eventDispatcher->dispatch($event);
            $this->supportedMimeTypes = $event->getMimeTypes();
        }

        return $this->supportedMimeTypes;
    }

    public function isSupported(string $mimeType): bool
    {
        return in_array($mimeType, $this->getSupportedImageMimeTypes(), true);
    }
}
