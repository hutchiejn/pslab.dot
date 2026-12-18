<div id="upload-files-box" class="card mb-4">
    <div class="card-header py-3 px-4">
        <h5 class="mb-0">{{ admin_lang('Files') }}</h5>
    </div>
    <div class="card-body p-4">
        <div class="uploaded-files">
            @foreach ($uploadedFiles as $uploadedFile)
                <div class="uploaded-file uploaded-file-{{ $uploadedFile->id }}">
                    <div class="uploaded-file-icon">
                        @if ($uploadedFile->isImage())
                            <img src="{{ $uploadedFile->getFileLink() }}" alt="{{ $uploadedFile->name }}" />
                        @else
                            <span class="vi vi-file" data-type="{{ $uploadedFile->extension }}"></span>
                        @endif
                    </div>
                    <div class="uploaded-file-info">
                        <h6 class="uploaded-file-name"><span class="success-mark"><i
                                    class="far fa-check-circle"></i></span>{{ $uploadedFile->getShortName() }}
                            <small class="ms-1">({{ $uploadedFile->getSize() }})</small>
                        </h6>
                        <p class="uploaded-file-time">{{ $uploadedFile->created_at->diffforhumans() }}</p>
                    </div>
                    <button class="uploaded-file-remove" data-id="{{ $uploadedFile->id }}"
                        data-delete-link="{{ route('admin.scripts.files.delete', [$uploadedFile->category->id, $uploadedFile->id]) }}">
                        <i class="fa fa-trash-alt"></i>
                    </button>
                </div>
            @endforeach
        </div>
        <div id="dropzone-wrapper" class="dropzone-container">
            <div class="dropzone-box">
                <div class="dropzone-box-cont">
                    <div class="dropzone-files">
                        <div class="dropzone-files-container">
                            <div id="dropzone" class="dropzone"></div>
                        </div>
                        <div id="upload-previews">
                            <div class="dz-preview dz-file-preview">
                                <div class="dz-fileicon">
                                    <img data-dz-thumbnail />
                                    <span class="vi vi-file" data-dz-extension></span>
                                </div>
                                <div class="dz-preview-content">
                                    <div class="dz-details">
                                        <div class="dz-details-info">
                                            <div class="dz-filename">
                                                <div class="dz-success-mark">
                                                    <span><i class="far fa-check-circle"></i></span>
                                                </div>
                                                <div class="dz-error-mark">
                                                    <span><i class="far fa-times-circle"></i></span>
                                                </div>
                                                <span data-dz-name></span>
                                                <div class="dz-size ms-1"></div>
                                            </div>
                                            <div class="dz-upload-percentage"></div>
                                        </div>
                                        <a class="dz-remove" data-dz-remove>
                                            <i class="fas fa-times fa-lg"></i>
                                        </a>
                                    </div>
                                    <div class="dz-progress">
                                        <span class="dz-upload" data-dz-uploadprogress></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="dropzone-wrapper">
                <div class="dropzone-drag" data-dz-click>
                    <div class="dropzone-drag-inner">
                        <div class="dropzone-drag-icon">
                            <i class="fas fa-plus fa-lg"></i>
                        </div>
                        <div>
                            <h6 class="dropzone-drag-title">
                                {{ admin_lang('Drop files here to upload') }}</h6>
                            <p class="text-muted mb-0 small">
                                {{ admin_lang('Drag and drop or click here to upload. All file types are allowed, with no maximum size.') }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="row g-3 mb-2">
            <div class="col-12">
                <label class="form-label">{{ admin_lang('Thumbnail') }} <span
                            class="red">*</span></label>
                <select name="thumbnail" class="form-select item-files-select">
                    <option value="" disabled @if(!isset($script) || !$script->thumbnail) selected @endif>Choose</option>
                    @if(isset($script) && $script->thumbnail)
                        <option value="current" selected>{{ admin_lang('Current File') }} ({{ basename($script->thumbnail) }})</option>
                    @endif
                    @foreach ($uploadedFiles as $uploadedFile)
                        <option value="{{ $uploadedFile->id }}" @selected(old('thumbnail') == $uploadedFile->id)>
                            {{ $uploadedFile->getShortName() }}
                        </option>
                    @endforeach
                </select>
                <div class="form-text">
                    {{ admin_lang('Thumbnail (.JPG or .PNG)') }}
                    @if(isset($script) && $script->thumbnail)
                        <br><small class="text-muted">{{ admin_lang('Leave as "Current File" to keep existing thumbnail, or select a new file to replace it') }}</small>
                    @endif
                </div>
            </div>


                <div class="col-12">
                    <label class="form-label">{{ admin_lang('Preview Image') }} <span
                            class="red">*</span></label>
                    <select name="preview_image" class="form-select item-files-select">
                        <option value="" disabled @if(!isset($script) || !$script->preview_image) selected @endif>Choose</option>
                        @if(isset($script) && $script->preview_image)
                            <option value="current" selected>{{ admin_lang('Current File') }} ({{ basename($script->preview_image) }})</option>
                        @endif
                        @foreach ($uploadedFiles as $uploadedFile)
                            <option value="{{ $uploadedFile->id }}" @selected(old('preview_image') == $uploadedFile->id)>
                                {{ $uploadedFile->getShortName() }}
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text">
                        {{ admin_lang('Preview image (.JPG or .PNG)') }}
                        @if(isset($script) && $script->preview_image)
                            <br><small class="text-muted">{{ admin_lang('Leave as "Current File" to keep existing preview image, or select a new file to replace it') }}</small>
                        @endif
                    </div>
                </div>



                <div class="col-12">
                    <label class="form-label">{{ admin_lang('Screenshots (Optional)') }}</label>
                    <select name="screenshots[]" class="form-select item-files-select" multiple>
                        @if(isset($script) && $script->screenshots)
                            @foreach($script->screenshots as $index => $screenshot)
                                <option value="current_{{ $index }}" selected>{{ admin_lang('Current Screenshot') }} {{ $index + 1 }} ({{ basename($screenshot) }})</option>
                            @endforeach
                        @endif
                        @foreach ($uploadedFiles as $uploadedFile)
                            <option value="{{ $uploadedFile->id }}" @selected(old('screenshots') ? in_array($uploadedFile->id, old('screenshots')) : false)>
                                {{ $uploadedFile->getShortName() }}
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text">
                        {{ admin_lang('Item screenshots images (.JPG or .PNG)') }}
                        @if(isset($script) && $script->screenshots)
                            <br><small class="text-muted">{{ admin_lang('Current screenshots are pre-selected. You can keep them, remove them, or add new ones') }}</small>
                        @endif
                    </div>
                </div>


        </div>
    </div>
</div>
@push('top_scripts')
    @include('admin.partials.dropzone-options')
    <script>
        "use strict";
        const uploadConfig = {!! json_encode([
            'upload_url' => route('admin.scripts.upload', $categoryId),
            'load_files_route' => route('admin.scripts.files.load', $categoryId),
            'translates' => [
                'format_bytes' => [admin_lang('B'), admin_lang('KB'), admin_lang('MB'), admin_lang('GB'), admin_lang('TB')],
                'errors' => [
                    'file_duplicate' => admin_lang('You cannot attach the same file twice'),
                    'file_empty' => admin_lang('Empty files cannot be uploaded'),
                ],
            ],
        ]) !!};
    </script>
@endpush
@push('styles_libs')
    <link rel="stylesheet" href="{{ asset('assets/vendor/libs/vironeer/vironeer-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/libs/dropzone/dropzone.min.css') }}">
@endpush
@push('scripts_libs')
    <script src="{{ asset('assets/vendor/libs/dropzone/dropzone.min.js') }}"></script>
@endpush
