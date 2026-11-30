<?php

// Constructs the differential corpus lacks: a closure in a written place, an anonymous class method, events, rule callbacks.
$form = new Form();
$form->addText('a');
$x = new class {
	public function m($form) {
		$form->addText('b');
		$f = function () use ($form) { $form['b']; $form['a']; };
		$form['b'];
	}
};
$a[function () use (&$form) { $form = 1; }]->p = 1;
$o->{$k = 'x'}->q = 2;
$o->{function ($z) use ($w) { return $z; }} = 3;
[$p, [$q, $r['k']], 'k' => $s->t] = $v;
foreach ($xs as $key => [$m, $n->o]) {}
$form->addText('c');
$h = fn () => $form['c'];
$form->onSuccess[] = function () use ($form) { $form['c']; $form->removeComponent($form['c']); };
$form->onClick[] = $cb = fn () => $form['a'];
$form->addRule(function () use ($form) { return $form['a']; });
unset($zz, $form->x, Foo::$bar);
$$name = 1;
${'lit'} = 2;
$form['a'];
static $st;
global $gl;
$i++;
$form->x = 5;
$form['a'];
class K {
	public $p;
	public function n() { $form = new Form(); $form->addText('z'); if ($c) { $form['z']; } else { return; } $form['z']; }
	private function helper($f) { $f->addText('y'); return; }
	public function o() { $form = new Form(); $this->helper($form); $form['y']; }
}
function g() { $c = $form->addContainer('c'); $c->addText('x'); $form['c']['x']; $e = $form['c']; $e['x']; }
