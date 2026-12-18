<?php
    $directFileToBig = admin_lang('file is too big max file size: {{maxFilesize}}MiB.');
    $dictResponseError = admin_lang('Server responded with {{statusCode}} code.');
?>
<script>
    "use strict";
    const dropzoneOptions = {
        dictDefaultMessage: "<?php echo e(admin_lang('Drop files here to upload')); ?>",
        dictFallbackMessage: "<?php echo e(admin_lang('Your browser does not support drag and drop file uploads.')); ?>",
        dictFallbackText: "<?php echo e(admin_lang('Please use the fallback form below to upload your files like in the olden days.')); ?>",
        dictFileTooBig: "<?php echo e($directFileToBig); ?>",
        dictInvalidFileType: "<?php echo e(admin_lang('You cannot upload files of this type.')); ?>",
        dictResponseError: "<?php echo e($dictResponseError); ?>",
        dictCancelUpload: "<?php echo e(admin_lang('Cancel upload')); ?>",
        dictCancelUploadConfirmation: "<?php echo e(admin_lang('Are you sure you want to cancel this upload?')); ?>",
        dictRemoveFile: "<?php echo e(admin_lang('Remove file')); ?>",
        dictMaxFilesExceeded: "<?php echo e(admin_lang('You can not upload any more files.')); ?>",
    };
</script><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\partials\dropzone-options.blade.php ENDPATH**/ ?>