<?php

namespace Saccharine\Templates\Contracts;

interface AcceptsUploadedAssetsInterface
{
    /**
     * MIME types accepted by admin UI file upload fields for this driver.
     *
     * @return array<int, string>
     */
    public function acceptedMimeTypes(): array;
}
