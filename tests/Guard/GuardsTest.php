<?php

use Juksgraphic\ChatBot\Config\Scope;
use Juksgraphic\ChatBot\Contracts\GuardInterface;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Guard\ForbiddenTopicsGuard;
use Juksgraphic\ChatBot\Guard\GuardChain;
use Juksgraphic\ChatBot\Guard\GuardResult;
use Juksgraphic\ChatBot\Guard\NoSourceGuard;
use Juksgraphic\ChatBot\Guard\QuestionLengthGuard;
use Juksgraphic\ChatBot\Rag\Source;

// ---------- GuardResult ----------

it('builds allow and refuse results', function () {
    $refused = GuardResult::refuse(GuardResult::TOO_LONG, 'detail');

    expect(GuardResult::allow()->allowed)->toBeTrue()
        ->and(GuardResult::allow()->reason)->toBeNull()
        ->and($refused->isRefused())->toBeTrue()
        ->and($refused->reason)->toBe('too_long')
        ->and($refused->detail)->toBe('detail');
});

// ---------- QuestionLengthGuard ----------

it('refuses questions that are too long', function () {
    $guard = new QuestionLengthGuard(10);

    expect($guard->check('0123456789', new Scope, null)->allowed)->toBeTrue()
        ->and($guard->check('01234567890', new Scope, null)->reason)->toBe(GuardResult::TOO_LONG)
        ->and($guard->check('éééééééééé', new Scope, null)->allowed)->toBeTrue();
});

it('refuses an invalid length', function () {
    new QuestionLengthGuard(0);
})->throws(ConfigurationException::class);

// ---------- ForbiddenTopicsGuard ----------

it('refuses a question naming a forbidden topic', function (string $question) {
    $scope = new Scope(forbiddenTopics: ['politique', 'conseils médicaux']);

    $result = (new ForbiddenTopicsGuard)->check($question, $scope, null);

    expect($result->reason)->toBe(GuardResult::FORBIDDEN_TOPIC);
})->with([
    'exact' => ['Que penses-tu de la politique ?'],
    'upper case and accents' => ['Des CONSEILS MEDICAUX svp'],
    'plural' => ['Donne-moi un conseil médical'],
]);

it('allows questions without a full forbidden topic', function (string $question) {
    $scope = new Scope(forbiddenTopics: ['politique', 'conseils médicaux']);

    expect((new ForbiddenTopicsGuard)->check($question, $scope, null)->allowed)->toBeTrue();
})->with([
    'other topic' => ['Quels sont vos délais de livraison ?'],
    'only one word of the topic' => ['Un conseil pour choisir ma taille ?'],
]);

it('allows everything without forbidden topics', function () {
    expect((new ForbiddenTopicsGuard)->check('politique', new Scope, null)->allowed)->toBeTrue();
});

// ---------- NoSourceGuard ----------

it('refuses in strict mode when nothing matches', function () {
    $result = (new NoSourceGuard)->check('Q', new Scope(strict: true), []);

    expect($result->reason)->toBe(GuardResult::NO_SOURCE);
});

it('allows when strict is off or there is no knowledge base', function () {
    expect((new NoSourceGuard)->check('Q', new Scope, [])->allowed)->toBeTrue()
        ->and((new NoSourceGuard)->check('Q', new Scope(strict: true), null)->allowed)->toBeTrue();
});

it('uses a minimum score', function () {
    $sources = [new Source('faq.md', 0, 'text', 1.5)];
    $strict = new Scope(strict: true);

    expect((new NoSourceGuard)->check('Q', $strict, $sources)->allowed)->toBeTrue()
        ->and((new NoSourceGuard(1.0))->check('Q', $strict, $sources)->allowed)->toBeTrue()
        ->and((new NoSourceGuard(2.0))->check('Q', $strict, $sources)->reason)->toBe(GuardResult::NO_SOURCE);
});

it('refuses a negative minimum score', function () {
    new NoSourceGuard(-1);
})->throws(ConfigurationException::class);

// ---------- GuardChain ----------

it('has three default guards', function () {
    expect(array_map(get_class(...), GuardChain::defaults()->guards))->toBe([
        QuestionLengthGuard::class,
        ForbiddenTopicsGuard::class,
        NoSourceGuard::class,
    ]);
});

it('stops at the first refusal', function () {
    $calls = new ArrayObject;
    $spy = fn (string $name, bool $allow) => new class($name, $allow, $calls) implements GuardInterface
    {
        public function __construct(private string $name, private bool $allow, private ArrayObject $calls) {}

        public function check(string $question, Scope $scope, ?array $sources): GuardResult
        {
            $this->calls[] = $this->name;

            return $this->allow ? GuardResult::allow() : GuardResult::refuse($this->name);
        }
    };

    $result = (new GuardChain([$spy('a', true), $spy('b', false), $spy('c', false)]))->check('Q', new Scope, null);

    expect($result->reason)->toBe('b')
        ->and($calls->getArrayCopy())->toBe(['a', 'b']);
});

it('allows everything when empty', function () {
    expect((new GuardChain)->check(str_repeat('x', 99999), new Scope(strict: true), [])->allowed)->toBeTrue();
});

it('adds a guard in a copy', function () {
    $chain = new GuardChain;

    expect($chain->with(new NoSourceGuard)->guards)->toHaveCount(1)
        ->and($chain->guards)->toBe([]);
});
