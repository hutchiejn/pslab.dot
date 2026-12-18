<p>Hello <?php echo e($contactName); ?>,</p>

<p>Thank you for contacting <?php echo e($siteName); ?>.</p>

<p>This reply is based on your email with the details below:</p>

<ul>
    <li><strong>Subject:</strong> <?php echo e($originalSubject); ?></li>
    <li><strong>Received:</strong> <?php echo e($receivedAt); ?></li>
</ul>

<p><strong>Your message:</strong></p>
<blockquote>
    <?php echo nl2br(e($originalMessageExcerpt)); ?>

</blockquote>

<p><strong>Our response:</strong></p>
<div>
    <?php echo $replyMessageHtml; ?>

</div>

<p>If you need anything else, just reply to this email.</p>

<p>Best regards,<br><?php echo e($siteName); ?> Team</p>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\emails\partials\contact-reply-body.blade.php ENDPATH**/ ?>