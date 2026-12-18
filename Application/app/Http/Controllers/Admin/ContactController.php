<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Validator;

class ContactController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $contacts = Contact::orderByDesc('created_at')->get();

        $contactEmails = $contacts->pluck('email')
            ->filter()
            ->map(fn($email) => strtolower(trim((string) $email)))
            ->filter()
            ->unique()
            ->values();

        $usersByEmail = collect();
        if ($contactEmails->isNotEmpty()) {
            $usersByEmail = User::whereIn(DB::raw('LOWER(email)'), $contactEmails->all())
                ->with(['subscription' => function ($query) {
                    $query->active();
                }])
                ->get()
                ->keyBy(fn($user) => strtolower((string) $user->email));
        }

        $contacts->transform(function ($contact) use ($usersByEmail) {
            $normalizedEmail = strtolower(trim((string) $contact->email));
            $matchedUser = $usersByEmail->get($normalizedEmail);

            $contact->is_registered_user = (bool) $matchedUser;
            $contact->is_subscribed_user = $matchedUser ? (bool) $matchedUser->subscription : false;

            return $contact;
        });

        return view('admin.contacts.index', ['contacts' => $contacts]);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $contact = Contact::findOrFail($id);
        
        // Mark as read
        if (!$contact->is_read) {
            $contact->is_read = true;
            $contact->save();
        }
        
        return view('admin.contacts.show', ['contact' => $contact]);
    }

    /**
     * Send reply email to contact.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function reply(Request $request, $id)
    {
        $contact = Contact::findOrFail($id);
        
        $validator = Validator::make($request->all(), [
            'reply_message' => ['required', 'string', 'min:10'],
        ]);
        
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back();
        }
        
        // Check SMTP settings
        if (!settings('smtp')->status) {
            toastr()->error(admin_lang('SMTP is not configured'));
            return back();
        }
        
        try {
            $replyMessageRaw = trim($request->reply_message);
            $replyMessage = nl2br(e($replyMessageRaw));
            $subject = 'Re: ' . $contact->subject;
            $siteName = settings('general')->site_name;
            $receivedAt = $contact->created_at ? $contact->created_at->format('M d, Y h:i A') : now()->format('M d, Y h:i A');
            $originalMessageExcerpt = Str::limit(trim((string) $contact->message), 500);
            $contactName = trim((string) $contact->name) !== '' ? $contact->name : 'there';

            $emailBody = view('emails.partials.contact-reply-body', [
                'contactName' => $contactName,
                'siteName' => $siteName,
                'originalSubject' => $contact->subject,
                'receivedAt' => $receivedAt,
                'originalMessageExcerpt' => $originalMessageExcerpt,
                'replyMessageHtml' => $replyMessage,
            ])->render();
            
            Mail::send('emails.contact-reply', [
                'emailBody' => $emailBody,
            ], function ($message) use ($contact, $subject, $siteName) {
                $message->to($contact->email, $contact->name)
                    ->from(settings('general')->contact_email, $siteName)
                    ->subject($subject);
            });
            
            // Mark as replied
            $contact->is_replied = true;
            $contact->reply_message = $replyMessageRaw;
            $contact->save();
            
            toastr()->success(admin_lang('Reply sent successfully'));
            return back();
        } catch (\Exception $e) {
            \Log::error('Contact reply error: ' . $e->getMessage());
            
            // Provide more specific error messages
            $errorMessage = admin_lang('Failed to send reply. Please check your SMTP settings.');
            if (strpos($e->getMessage(), 'authenticate') !== false) {
                $errorMessage = admin_lang('SMTP Authentication failed. Please verify your email username and password.');
            } elseif (strpos($e->getMessage(), 'Connection') !== false) {
                $errorMessage = admin_lang('Could not connect to SMTP server. Please check host and port settings.');
            }
            
            toastr()->error($errorMessage);
            return back();
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $contact = Contact::findOrFail($id);
        $contact->delete();
        
        toastr()->success(admin_lang('Contact deleted successfully'));
        return back();
    }
}
