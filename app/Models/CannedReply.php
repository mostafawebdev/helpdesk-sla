<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CannedReply extends Model
{
    protected $fillable = ['title', 'body', 'use_count'];

    /**
     * Canned replies carry placeholders so an agent does not have to retype the
     * customer's name or the reference. Everything is replaced or left alone;
     * nothing is evaluated.
     *
     * @param  array<string, string>  $values
     */
    public function render(array $values): string
    {
        $replacements = [];

        foreach ($values as $key => $value) {
            $replacements['{{'.$key.'}}'] = $value;
        }

        return strtr($this->body, $replacements);
    }

    /** @return list<string> */
    public static function placeholders(): array
    {
        return ['requester_name', 'agent_name', 'ticket_reference', 'ticket_subject'];
    }
}
