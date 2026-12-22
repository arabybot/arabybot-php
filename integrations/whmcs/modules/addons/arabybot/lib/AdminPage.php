<?php

namespace WHMCS\Module\Addon\Arabybot;

use Exception;
use WHMCS\Database\Capsule;

/** Addons > ArabyBot WhatsApp: the connection, which template each message uses, a test and the last messages. */
class AdminPage
{
    /** @var array<string, string> */
    private $words;

    /** @var string */
    private $link;

    /** @var array<string, array>|null usable templates by "name|language" */
    private $templates;

    public function __construct(array $vars)
    {
        $this->words = isset($vars['_lang']) && is_array($vars['_lang']) ? $vars['_lang'] : [];
        $this->link  = isset($vars['modulelink']) ? $vars['modulelink'] : 'addonmodules.php?module=arabybot';
    }

    public function show(array $post)
    {
        $out = '';
        $api = new Api(Settings::key(), Settings::get('From'));
        try {
            $me              = $api->me();
            $this->templates = self::usable($api->templates());
        } catch (Exception $e) {
            return $this->box('danger', $this->say('not_connected') . ' ' . self::h($e->getMessage())) . '<p>' . $this->say('where_key') . '</p>' . $this->messages();
        }
        if ($post !== []) {
            if (function_exists('check_token')) {
                check_token('WHMCS.admin.default');
            }
            $out .= isset($post['arabybot_test']) ? $this->test($api, $post) : $this->save($post);
        }
        $numbers = array_map(function ($n) {
            return '+' . $n['number'] . ($n['name'] !== '' ? ' (' . $n['name'] . ')' : '');
        }, isset($me['numbers']) ? $me['numbers'] : []);
        $out .= $this->box('success', $this->say('connected') . ' <strong dir="ltr">' . self::h(implode(', ', $numbers)) . '</strong>');

        return $out . '<p>' . $this->say('intro') . '</p>' . $this->rules() . $this->testForm() . $this->messages();
    }

    /** Templates whose only values are numbered ones in the body: those the module can fill. */
    private static function usable(array $all)
    {
        $list = [];
        foreach ($all as $t) {
            $example   = isset($t['example']) ? $t['example'] : [];
            $variables = isset($example['variables']) ? $example['variables'] : [];
            $extra     = array_diff(array_keys($example), ['to', 'template', 'language', 'variables']);
            if ($extra === [] && $variables === array_values($variables) && strtoupper($t['category']) !== 'AUTHENTICATION' && in_array($t['status'], ['APPROVED', 'PENDING'], true)) {
                $list[$t['name'] . '|' . $t['language']] = $t + ['count' => count($variables)];
            }
        }
        ksort($list);

        return $list;
    }

    private function save(array $post)
    {
        $problems = [];
        foreach (Events::ALL as $event => $about) {
            $in     = isset($post['rule'][$event]) && is_array($post['rule'][$event]) ? $post['rule'][$event] : [];
            $pick   = function ($side) use ($in) {
                $chosen = isset($in[$side]) ? html_entity_decode((string) $in[$side], ENT_QUOTES, 'UTF-8') : '';

                return isset($this->templates[$chosen]) ? $chosen : '';
            };
            $rule   = ['enabled' => ! empty($in['on']), 'ar' => $pick('ar'), 'en' => $pick('en'), 'fields' => []];
            $counts = array_unique(array_map(function ($key) {
                return $this->templates[$key]['count'];
            }, array_filter([$rule['ar'], $rule['en']])));
            for ($i = 0; $i < ($counts ? max($counts) : 0); $i++) {
                $field            = isset($in['fields'][$i]) ? (string) $in['fields'][$i] : '';
                $rule['fields'][] = isset(Events::FIELDS[$field]) ? $field : (isset($about['fields'][$i]) ? $about['fields'][$i] : 'first_name');
            }
            if ($rule['enabled'] && $counts === []) {
                $problems[]      = $this->say('event_' . $event) . ': ' . $this->say('needs_template');
                $rule['enabled'] = false;
            } elseif (count($counts) > 1) {
                $problems[]      = $this->say('event_' . $event) . ': ' . $this->say('needs_same');
                $rule['enabled'] = false;
            }
            Store::saveRule($event, $rule);
        }

        return $this->box('success', $this->say('saved')) . ($problems ? $this->box('warning', implode('<br>', $problems)) : '');
    }

    private function test(Api $api, array $post)
    {
        $event = isset($post['event'], Events::ALL[$post['event']]) ? $post['event'] : '';
        $phone = preg_replace('/\D+/', '', isset($post['phone']) ? (string) $post['phone'] : '');
        $rule  = $event !== '' ? Store::rule($event) : null;
        $tpl   = $rule ? Queue::template($rule, isset($post['side']) && $post['side'] === 'ar' ? 'arabic' : 'english') : null;
        if ($tpl === null || strlen($phone) < 8) {
            return $this->box('warning', $this->say('test_missing'));
        }
        try {
            $api->send($phone, $tpl[0], $tpl[1], array_map(function ($field) {
                return Events::FIELDS[$field];
            }, $rule['fields']), Queue::install() . 'test-' . uniqid());
        } catch (Exception $e) {
            return $this->box('danger', $this->say('test_failed') . ' ' . self::h($e->getMessage()));
        }

        return $this->box('success', $this->say('test_sent'));
    }

    private function rules()
    {
        $out = '';
        foreach (Events::ALL as $event => $about) {
            $rule  = Store::rule($event);
            $mine  = Events::templateName($event);
            $ar    = $rule['ar'] ?: $this->suggested($mine, 'ar');
            $en    = $rule['en'] ?: $this->suggested($mine, 'en');
            $count = max(array_merge([0], array_map(function ($key) {
                return isset($this->templates[$key]) ? $this->templates[$key]['count'] : 0;
            }, [$ar, $en])));
            $name  = 'rule[' . $event . ']';
            $out  .= '<div class="panel panel-default"><div class="panel-heading"><label style="margin:0">'
                . '<input type="checkbox" name="' . $name . '[on]" value="1"' . ($rule['enabled'] ? ' checked' : '') . '> <strong>' . $this->say('event_' . $event) . '</strong></label></div>'
                . '<div class="panel-body"><div class="row"><div class="col-sm-6"><label>' . $this->say('template_ar') . '</label>' . $this->select($name . '[ar]', $ar) . '</div>'
                . '<div class="col-sm-6"><label>' . $this->say('template_en') . '</label>' . $this->select($name . '[en]', $en) . '</div></div>';
            if ($count > 0) {
                $out .= '<div class="row" style="margin-top:12px">';
                for ($i = 0; $i < $count; $i++) {
                    $chosen = isset($rule['fields'][$i]) ? $rule['fields'][$i] : (isset($about['fields'][$i]) ? $about['fields'][$i] : 'first_name');
                    $out   .= '<div class="col-sm-3" style="margin-bottom:8px"><label dir="ltr">{{' . ($i + 1) . '}}</label><select class="form-control" name="' . $name . '[fields][' . $i . ']">';
                    foreach (array_keys(Events::FIELDS) as $field) {
                        $out .= '<option value="' . $field . '"' . ($field === $chosen ? ' selected' : '') . '>' . $this->say('field_' . $field) . '</option>';
                    }
                    $out .= '</select></div>';
                }
                $out .= '</div>';
            }
            $out .= '<details style="margin-top:12px"><summary>' . $this->say('ready_text') . '</summary><p style="margin-top:8px">' . $this->say('ready_how') . ' <code>' . $mine . '</code></p><div class="row">';
            foreach (['ar' => 'rtl', 'en' => 'ltr'] as $side => $dir) {
                $out .= '<div class="col-sm-6"><textarea class="form-control" rows="6" readonly dir="' . $dir . '" onclick="this.select()">' . self::h($about[$side]) . '</textarea></div>';
            }
            $samples = [];
            foreach ($about['fields'] as $i => $field) {
                $samples[] = '{{' . ($i + 1) . '}} = ' . Events::FIELDS[$field];
            }
            $out .= '</div><p style="margin-top:8px">' . $this->say('samples') . ' <bdi dir="ltr">' . self::h(implode(' · ', $samples)) . '</bdi></p></details></div></div>';
        }

        return '<form method="post" action="' . self::h($this->link) . '">' . self::token() . $out . '<p><button class="btn btn-primary" name="arabybot_save" value="1">' . $this->say('save') . '</button></p></form>';
    }

    /** The ready text's own template, once it is in the account. */
    private function suggested($name, $language)
    {
        foreach (array_keys($this->templates) as $key) {
            if (strpos($key, $name . '|' . $language) === 0) {
                return $key;
            }
        }

        return '';
    }

    private function select($name, $chosen)
    {
        $out = '<select class="form-control" name="' . $name . '"><option value="">' . $this->say('none') . '</option>';
        if ($chosen !== '' && ! isset($this->templates[$chosen])) {
            $out .= '<option value="" selected>' . self::h(str_replace('|', ' · ', $chosen)) . ' · ' . $this->say('gone') . '</option>';
        }
        foreach ($this->templates as $key => $t) {
            $out .= '<option value="' . self::h($key) . '"' . ($key === $chosen ? ' selected' : '') . '>' . self::h($t['name'] . ' · ' . $t['language']) . ($t['status'] === 'PENDING' ? ' · ' . $this->say('in_review') : '') . '</option>';
        }

        return $out . '</select>';
    }

    private function testForm()
    {
        $events = '';
        foreach (array_keys(Events::ALL) as $event) {
            $events .= '<option value="' . $event . '">' . $this->say('event_' . $event) . '</option>';
        }

        return '<div class="panel panel-default"><div class="panel-heading"><strong>' . $this->say('test_title') . '</strong></div><div class="panel-body"><p>' . $this->say('test_about') . '</p>'
            . '<form method="post" class="form-inline" action="' . self::h($this->link) . '">' . self::token()
            . '<select class="form-control" name="event">' . $events . '</select> '
            . '<select class="form-control" name="side"><option value="ar">' . $this->say('arabic') . '</option><option value="en">' . $this->say('english') . '</option></select> '
            . '<input class="form-control" name="phone" dir="ltr" inputmode="tel" placeholder="201001234567" aria-label="' . $this->say('phone') . '"> '
            . '<button class="btn btn-default" name="arabybot_test" value="1">' . $this->say('test_button') . '</button></form></div></div>';
    }

    private function messages()
    {
        $rows = Capsule::table(Store::MESSAGES)->orderBy('id', 'desc')->limit(50)->get();
        $out  = '<div class="panel panel-default"><div class="panel-heading"><strong>' . $this->say('last_title') . '</strong></div>';
        if (count($rows) === 0) {
            return $out . '<div class="panel-body">' . $this->say('last_none') . '</div></div>';
        }
        $label = ['sent' => 'success', 'waiting' => 'info', 'sending' => 'info', 'failed' => 'danger', 'unknown' => 'warning', 'skipped' => 'default'];
        $out  .= '<div class="table-responsive"><table class="table table-striped" style="margin:0"><thead><tr><th>' . $this->say('col_time') . '</th><th>' . $this->say('col_event') . '</th><th>' . $this->say('col_client') . '</th><th>' . $this->say('col_status') . '</th><th>' . $this->say('col_note') . '</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $out .= '<tr><td dir="ltr">' . self::h($row->created_at) . '</td><td>' . $this->say('event_' . $row->event) . ' <small dir="ltr">#' . (int) $row->subject_id . '</small></td><td>'
                . ($row->client_id ? '<a href="clientssummary.php?userid=' . (int) $row->client_id . '">#' . (int) $row->client_id . '</a>' : '-')
                . '</td><td><span class="label label-' . $label[$row->status] . '">' . $this->say('status_' . $row->status) . '</span></td><td>' . self::h($row->note) . '</td></tr>';
        }

        return $out . '</tbody></table></div></div>';
    }

    private function box($kind, $html)
    {
        return '<div class="alert alert-' . $kind . '">' . $html . '</div>';
    }

    private function say($word)
    {
        return isset($this->words[$word]) ? $this->words[$word] : $word;
    }

    private static function token()
    {
        return function_exists('generate_token') ? generate_token('form') : '';
    }

    private static function h($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}
