@extends('admin.layouts.form')
@section('title', admin_lang('Contact Message'))
@section('back', route('admin.contacts.index'))
@section('container', 'container-max-lg')
@section('content')
    <div class="card mb-3 custom-card">
        <div class="card-header">
            <h5 class="mb-0">{{ admin_lang('Message Details') }}</h5>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-3">
                <div class="col-lg-6">
                    <label class="form-label"><strong>{{ admin_lang('Name') }}:</strong></label>
                    <p class="mb-0">{{ $contact->name }}</p>
                </div>
                <div class="col-lg-6">
                    <label class="form-label"><strong>{{ admin_lang('Email') }}:</strong></label>
                    <p class="mb-0">
                        <a href="mailto:{{ $contact->email }}">{{ $contact->email }}</a>
                    </p>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label"><strong>{{ admin_lang('Subject') }}:</strong></label>
                <p class="mb-0">{{ $contact->subject }}</p>
            </div>
            <div class="mb-3">
                <label class="form-label"><strong>{{ admin_lang('Date') }}:</strong></label>
                <p class="mb-0">{{ dateFormat($contact->created_at) }}</p>
            </div>
            <div class="mb-3">
                <label class="form-label"><strong>{{ admin_lang('Status') }}:</strong></label>
                <p class="mb-0">
                    @if ($contact->is_replied)
                        <span class="badge bg-success">{{ admin_lang('Replied') }}</span>
                    @elseif ($contact->is_read)
                        <span class="badge bg-info">{{ admin_lang('Read') }}</span>
                    @else
                        <span class="badge bg-warning">{{ admin_lang('Unread') }}</span>
                    @endif
                </p>
            </div>
            <div>
                <label class="form-label"><strong>{{ admin_lang('Message') }}:</strong></label>
                <div class="p-3 bg-light rounded">
                    {!! nl2br(e($contact->message)) !!}
                </div>
            </div>
        </div>
    </div>

    @if (!empty($contact->reply_message))
        <div class="card mb-3 custom-card">
            <div class="card-header">
                <h5 class="mb-0">{{ admin_lang('Saved Reply') }}</h5>
            </div>
            <div class="card-body">
                <div class="p-3 bg-light rounded border">
                    {!! nl2br(e($contact->reply_message)) !!}
                </div>
            </div>
        </div>
    @endif


    <div class="card custom-card">
        <div class="card-header">
            <h5 class="mb-0">{{ admin_lang('Send Reply') }}</h5>
        </div>
        <div class="card-body">
            @if (!settings('smtp')->status)
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    {{ admin_lang('SMTP is not configured. Please configure SMTP settings to send replies.') }}
                </div>
            @else
                <form action="{{ route('admin.contacts.reply', $contact->id) }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">{{ admin_lang('Reply Message') }} : <span class="red">*</span></label>
                        <textarea name="reply_message" class="form-control" rows="8" placeholder="{{ admin_lang('Enter your reply message...') }}" required>{{ old('reply_message', $contact->reply_message) }}</textarea>
                        <small class="form-text text-muted">
                            {{ admin_lang('This will be sent to') }}: {{ $contact->email }}
                        </small>
                        <small class="form-text text-muted d-block mt-1">
                            <i class="fas fa-info-circle me-1"></i>{{ admin_lang('Line breaks will be preserved in the email') }}
                        </small>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="far fa-paper-plane me-2"></i>{{ admin_lang('Send Reply') }}
                    </button>
                </form>
            @endif
        </div>
    </div>
@endsection
