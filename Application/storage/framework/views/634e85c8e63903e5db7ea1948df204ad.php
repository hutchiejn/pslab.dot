
<?php
    $shareUrl = url($link);
    $shareTitle = trim((string) ($title ?? ''));
    $shareImage = !empty($image) ? url($image) : null;

    $encodedShareUrl = rawurlencode($shareUrl);
    $encodedShareTitle = rawurlencode($shareTitle);
    $encodedWhatsAppText = rawurlencode(
        trim(($shareTitle !== '' ? $shareTitle . ' ' : '') . $shareUrl)
    );

    // Pinterest URL is prebuilt in PHP to avoid inline Blade directives inside href.
    $pinterestQuery = [
        'url' => $shareUrl,
    ];

    if ($shareImage) {
        $pinterestQuery['media'] = $shareImage;
    }

    if ($shareTitle !== '') {
        $pinterestQuery['description'] = $shareTitle;
    }

    $pinterestShareUrl = 'https://pinterest.com/pin/create/button/?'
        . http_build_query($pinterestQuery, '', '&', PHP_QUERY_RFC3986);
?>

<div class="socials <?php echo e($socials_classes ?? ''); ?>">
    <a
        href="https://www.facebook.com/sharer/sharer.php?u=<?php echo e($encodedShareUrl); ?>"
        target="_blank"
        rel="noopener noreferrer"
        class="social-btn social-facebook"
        data-bs-toggle="tooltip"
        data-bs-placement="top"
        title="Share on Facebook">
        <i class="fab fa-facebook-f"></i>
    </a>

    <a
        href="https://twitter.com/intent/tweet?url=<?php echo e($encodedShareUrl); ?><?php if($shareTitle !== ''): ?>&text=<?php echo e($encodedShareTitle); ?><?php endif; ?>"
        target="_blank"
        rel="noopener noreferrer"
        class="social-btn social-x"
        data-bs-toggle="tooltip"
        data-bs-placement="top"
        title="Share on X (Twitter)">
        <i class="fa-brands fa-x-twitter"></i>
    </a>

    <a
        href="https://www.linkedin.com/shareArticle?mini=true&url=<?php echo e($encodedShareUrl); ?>"
        target="_blank"
        rel="noopener noreferrer"
        class="social-btn social-linkedin"
        data-bs-toggle="tooltip"
        data-bs-placement="top"
        title="Share on LinkedIn">
        <i class="fab fa-linkedin"></i>
    </a>

    <a
        href="https://wa.me/?text=<?php echo e($encodedWhatsAppText); ?>"
        target="_blank"
        rel="noopener noreferrer"
        class="social-btn social-whatsapp"
        data-bs-toggle="tooltip"
        data-bs-placement="top"
        title="Share on WhatsApp">
        <i class="fab fa-whatsapp"></i>
    </a>

    <a
        href="<?php echo e($pinterestShareUrl); ?>"
        target="_blank"
        rel="noopener noreferrer"
        class="social-btn social-pinterest"
        data-bs-toggle="tooltip"
        data-bs-placement="top"
        title="Share on Pinterest">
        <i class="fab fa-pinterest"></i>
    </a>
</div><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\partials\share-buttons.blade.php ENDPATH**/ ?>