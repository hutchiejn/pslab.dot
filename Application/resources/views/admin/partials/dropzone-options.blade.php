@php
    $directFileToBig = admin_lang('file is too big max file size: {{maxFilesize}}MiB.');
    $dictResponseError = admin_lang('Server responded with {{statusCode}} code.');
@endphp
<script>
    "use strict";
    const dropzoneOptions = {
        dictDefaultMessage: "{{ admin_lang('Drop files here to upload') }}",
        dictFallbackMessage: "{{ admin_lang('Your browser does not support drag and drop file uploads.') }}",
        dictFallbackText: "{{ admin_lang('Please use the fallback form below to upload your files like in the olden days.') }}",
        dictFileTooBig: "{{ $directFileToBig }}",
        dictInvalidFileType: "{{ admin_lang('You cannot upload files of this type.') }}",
        dictResponseError: "{{ $dictResponseError }}",
        dictCancelUpload: "{{ admin_lang('Cancel upload') }}",
        dictCancelUploadConfirmation: "{{ admin_lang('Are you sure you want to cancel this upload?') }}",
        dictRemoveFile: "{{ admin_lang('Remove file') }}",
        dictMaxFilesExceeded: "{{ admin_lang('You can not upload any more files.') }}",
    };
</script>