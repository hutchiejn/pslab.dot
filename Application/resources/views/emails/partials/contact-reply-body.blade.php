<p>Hello {{ $contactName }},</p>

<p>Thank you for contacting {{ $siteName }}.</p>

<p>This reply is based on your email with the details below:</p>

<ul>
    <li><strong>Subject:</strong> {{ $originalSubject }}</li>
    <li><strong>Received:</strong> {{ $receivedAt }}</li>
</ul>

<p><strong>Your message:</strong></p>
<blockquote>
    {!! nl2br(e($originalMessageExcerpt)) !!}
</blockquote>

<p><strong>Our response:</strong></p>
<div>
    {!! $replyMessageHtml !!}
</div>

<p>If you need anything else, just reply to this email.</p>

<p>Best regards,<br>{{ $siteName }} Team</p>
