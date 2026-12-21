<?php
/**
 * An uploaded SVG is cleaned of anything that runs, however the markup is spelled.
 *
 * Run with: php tests/php/svg-sanitiser-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

function blueworx_feature_enabled( $key ) {
	return false;
}

require __DIR__ . '/../../includes/media-tools.php';

$svg = 'xmlns="http://www.w3.org/2000/svg"';
$xl  = 'xmlns:q="http://www.w3.org/1999/xlink"';

echo "Plain markup\n";
$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><script>alert(1)</script><rect onclick=\"x()\" width=\"1\"/></svg>" );
check( 'a script element goes', false === strpos( $clean, 'script' ), true );
check( 'an event handler goes', false === strpos( $clean, 'onclick' ), true );
check( 'the drawing stays', false !== strpos( $clean, '<rect' ), true );

echo "\nThe same things under another prefix\n";
$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><x:script xmlns:x=\"http://www.w3.org/2000/svg\">alert(1)</x:script></svg>" );
check( 'a prefixed script element goes', false === strpos( $clean, 'script' ), true );

$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><y:foreignObject xmlns:y=\"http://www.w3.org/2000/svg\"><b xmlns=\"http://www.w3.org/1999/xhtml\" onload=\"x()\"/></y:foreignObject></svg>" );
check( 'a prefixed foreignObject goes', false === stripos( $clean, 'foreignObject' ), true );

$clean = blueworx_media_sanitize_svg_markup( "<svg $svg $xl><a q:href=\"javascript:alert(1)\"><text>x</text></a></svg>" );
check( 'a javascript link under a made-up xlink prefix goes', false === strpos( $clean, 'javascript' ), true );
check( 'the link text stays', false !== strpos( $clean, '<text>x</text>' ), true );

$clean = blueworx_media_sanitize_svg_markup( "<svg $svg $xl><rect q:onclick=\"x()\" width=\"1\"/></svg>" );
check( 'a prefixed event handler goes', false === strpos( $clean, 'onclick' ), true );

$clean = blueworx_media_sanitize_svg_markup( "<svg $svg $xl><use q:href=\"https://evil.example/a.svg#x\"/><use q:href=\"#local\"/></svg>" );
check( 'an off-site reference goes', false === strpos( $clean, 'evil.example' ), true );
check( 'a reference inside the file stays', false !== strpos( $clean, '#local' ), true );

echo "\nStyle elements\n";
$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><style>.a{fill:red}</style><rect class=\"a\"/></svg>" );
check( 'plain colours in a style element stay', false !== strpos( $clean, '.a{fill:red}' ), true );

$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><style>.a{fill:url(#g)}</style></svg>" );
check( 'a gradient inside the file stays', false !== strpos( $clean, 'url(#g)' ), true );

foreach ( array( 'url( "#g" )', "url( '#g' )", 'url(  #g )', 'url("#g")' ) as $reference ) {
	$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><style>.a{fill:$reference}</style></svg>" );
	check( "a gradient written $reference stays", false !== strpos( $clean, '#g' ), true );
}

$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><rect style=\"fill:url( '#g' )\"/></svg>" );
check( 'a gradient inside a style attribute stays', false !== strpos( $clean, '#g' ), true );

$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><rect style=\"fill:url(http://evil.example/a.svg#g)\"/></svg>" );
check( 'an outside address in a style attribute goes', false === strpos( $clean, 'evil.example' ), true );

$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><style>.a{fill:url( 'http://evil.example/a.svg#g' )}</style></svg>" );
check( 'a quoted outside address ending in #g goes', false === strpos( $clean, 'evil.example' ), true );

$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><style>@import url(http://evil.example/x.css);</style></svg>" );
check( 'an import from another site goes', false === strpos( $clean, 'evil.example' ), true );

$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><s:style xmlns:s=\"http://www.w3.org/2000/svg\">.a{background:url('http://evil.example/p.png')}</s:style></svg>" );
check( 'a prefixed style element that fetches from another site goes', false === strpos( $clean, 'evil.example' ), true );

echo "\nEvery outside reference in a style that also holds a gradient\n";
// Each pairs a gradient inside the file with an outside image. The gradient
// alone is kept, so each of these used to be judged by the gradient.
$outside = array(
	'an escaped url()'              => '\\75 rl(http://evil.example/p.png)',
	'a url() with a plain escape'   => 'u\\rl(http://evil.example/p.png)',
	'an escaped capital URL()'      => '\\55\\52\\4c(http://evil.example/p.png)',
	'an image-set() with a string'  => 'image-set("http://evil.example/p.png" 1x)',
	'a -webkit-image-set()'         => '-webkit-image-set("http://evil.example/p.png" 1x)',
	'an image() with a string'      => 'image("http://evil.example/p.png")',
	'a cross-fade()'                => 'cross-fade("http://evil.example/p.png", "#x")',
	'a src()'                       => 'src("http://evil.example/p.png")',
	'a url() with an escaped quote' => 'url(\\22 http://evil.example/p.png\\22)',
);

foreach ( $outside as $label => $reference ) {
	$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><rect style=\"fill:url(#g);background-image:" . htmlspecialchars( $reference, ENT_QUOTES ) . '"/></svg>' );
	check( "a style attribute with a gradient and $label goes", false === strpos( $clean, 'evil.example' ), true );

	$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><style>.a{fill:url(#g)}.b{background:" . htmlspecialchars( $reference, ENT_NOQUOTES ) . '}</style></svg>' );
	check( "a style element with a gradient and $label goes", false === strpos( $clean, 'evil.example' ), true );
}

$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><style>@\\69mport 'http://evil.example/x.css';</style></svg>" );
check( 'an escaped @import goes', false === strpos( $clean, 'evil.example' ), true );

echo "\nPresentation attributes\n";
foreach ( array( 'fill', 'stroke', 'filter', 'mask', 'clip-path', 'marker-start', 'cursor' ) as $attribute ) {
	$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><rect $attribute=\"url(https://evil.example/a.svg#g)\" width=\"1\"/></svg>" );
	check( "an outside address in $attribute goes", false === strpos( $clean, 'evil.example' ), true );
}

$clean = blueworx_media_sanitize_svg_markup( "<svg $svg><rect fill=\"url(#g)\" clip-path=\"url( '#c' )\" width=\"1\"/></svg>" );
check( 'a gradient in fill stays', false !== strpos( $clean, 'fill="url(#g)"' ), true );
check( 'a clip path in clip-path stays', false !== strpos( $clean, '#c' ), true );

echo "\nRefused outright\n";
check( 'a DOCTYPE', blueworx_media_sanitize_svg_markup( "<!DOCTYPE svg [<!ENTITY a \"b\">]><svg $svg/>" ), false );
check( 'not an svg', blueworx_media_sanitize_svg_markup( '<html/>' ), false );
check( 'empty', blueworx_media_sanitize_svg_markup( '' ), false );

finish();
