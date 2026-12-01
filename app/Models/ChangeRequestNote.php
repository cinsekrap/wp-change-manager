<?php

namespace App\Models;

use App\Models\Concerns\TimestampsToTheMicrosecond;
use Illuminate\Database\Eloquent\Model;

class ChangeRequestNote extends Model
{
    use TimestampsToTheMicrosecond;

    protected $fillable = ['change_request_id', 'user_id', 'note'];

    public function changeRequest()
    {
        return $this->belongsTo(ChangeRequest::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Notes the app writes for itself when something else happens. They sit in
     * the same table as what people write, and would bury a handover note.
     */
    private const SYSTEM_PREFIXES = [
        'Item #', 'Priority changed from ', 'Assigned to ', 'Unassigned', 'Bulk assigned to ', 'Bulk unassigned',
        'Approval override cleared', 'Added approver: ', 'Removed approver: ', 'Added default approvers',
        'Sent for approval', 'Approval email resent to ', 'Approval gate overridden', 'Training email ', 'Training confirmed by ',
        'Clarification response received', 'Automated chase', ChangeRequest::SLA_BREACH_NOTE,
        // A clinician's "no" on content. The older wording stays so notes
        // written before the change are still recognised.
        'Asked for changes: ', 'Clinical approval not given',
        ChangeRequest::COPY_CHANGED_NOTE,
    ];

    private const QUESTION_PREFIX = 'Clarification requested: ';

    private const ANSWER_PREFIX = 'Requester response to clarification request: ';

    /**
     * Something a person said: a note for colleagues, a question to the
     * requester, or the requester's answer.
     */
    public function isConversation(): bool
    {
        // With no user, only the requester's answer is someone talking.
        if ($this->user_id === null) {
            return $this->isAnswer();
        }

        return collect(self::SYSTEM_PREFIXES)
            ->doesntContain(fn ($prefix) => str_starts_with($this->note, $prefix));
    }

    public function isQuestion(): bool
    {
        return str_starts_with($this->note, self::QUESTION_PREFIX);
    }

    public function isAnswer(): bool
    {
        return $this->user_id === null && str_starts_with($this->note, 'Requester respon');
    }

    /**
     * The words themselves, without the label the history needs to tell a
     * question or answer apart from a note.
     */
    public function spokenText(): string
    {
        foreach ([self::QUESTION_PREFIX, self::ANSWER_PREFIX] as $prefix) {
            if (str_starts_with($this->note, $prefix)) {
                return substr($this->note, strlen($prefix));
            }
        }

        return $this->note;
    }
}
