import path from 'node:path';
import { test, expect, Page } from './helpers/test';
import { resetPlugin, shell, wp } from './helpers/wp';
import { FAKE, bucketObjects, configureFakeS3, installFakeS3, localUploads, putObject, uninstallFakeS3 } from './helpers/fake-s3';

/**
 * #146: with offloading on, the core, plugin and theme update and install
 * screens keep their media on the bucket (the admin bar's site icon among
 * them), while the upgrader keeps its packages on disk.
 */
const ICON_KEY = 'uploads/2026/09/e2e-site-icon.png';
const SCREENS = [ '/wp-admin/update-core.php', '/wp-admin/plugin-install.php', '/wp-admin/theme-install.php' ];
const ZIP_PLUGIN = 'diluxone-offload-e2e-zip';
const ZIP_DIR = 'build/e2e-fixtures';
const ZIP = `${ ZIP_DIR }/${ ZIP_PLUGIN }.zip`;
const CONTAINER_PLUGIN = '/var/www/html/wp-content/plugins/diluxone-offload-wordpress';

let iconId = 0;

test.describe.configure( { mode: 'serial' } );

test.beforeAll( async () => {
	await installFakeS3();
	configureFakeS3( 'OFFLOADING_ACTIVE' );
	await putObject( ICON_KEY, 'the site icon' );
	iconId = Number( wp( [ 'eval', `$id = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'e2e-site-icon', 'post_status' => 'inherit' ), '2026/09/e2e-site-icon.png' ); update_post_meta( $id, '_wp_attached_file', '2026/09/e2e-site-icon.png' ); update_option( 'site_icon', $id ); echo $id;` ] ) );
	expect( iconId ).toBeGreaterThan( 0 );
	// A one-file plugin, zipped where the browser can pick it up.
	wp( [ 'eval', `wp_mkdir_p( '${ CONTAINER_PLUGIN }/${ ZIP_DIR }' ); $z = new ZipArchive(); $z->open( '${ CONTAINER_PLUGIN }/${ ZIP }', ZipArchive::CREATE | ZipArchive::OVERWRITE ); $z->addFromString( '${ ZIP_PLUGIN }/${ ZIP_PLUGIN }.php', "<?php\\n/**\\n * Plugin Name: DiluxOne Offload e2e zip\\n */\\n" ); $z->close();` ] );
} );

test.afterAll( async () => {
	wp( [ 'eval', `delete_option( 'site_icon' ); wp_delete_post( ${ iconId }, true );` ] );
	shell( `rm -rf /var/www/html/wp-content/plugins/${ ZIP_PLUGIN } ${ CONTAINER_PLUGIN }/${ ZIP }` );
	resetPlugin();
	await uninstallFakeS3();
} );

/** The admin bar's site icon points to the bucket, and the bucket serves it. */
async function expectIconFromBucket( page: Page ): Promise< void > {
	const icon = page.locator( '#wp-admin-bar-site-name img.site-icon' );
	await expect( icon ).toHaveCount( 1 );
	const src = ( await icon.getAttribute( 'src' ) ) ?? '';
	expect( src ).toBe( `${ FAKE.publicUrl }/${ ICON_KEY }` );
	const res = await page.request.get( src );
	expect( res.status() ).toBe( 200 );
}

for ( const screen of SCREENS ) {
	test( `the admin bar site icon loads from the bucket on ${ screen }`, async ( { page } ) => {
		await page.goto( screen );
		await expectIconFromBucket( page );
	} );
}

test( 'the admin bar site icon loads from the bucket on update.php, after a plugin zip upload', async ( { page } ) => {
	await page.goto( '/wp-admin/plugin-install.php?tab=upload' );
	await page.locator( '#pluginzip' ).setInputFiles( path.resolve( __dirname, '../..', ZIP ) );
	await Promise.all( [ page.waitForURL( /update\.php\?action=upload-plugin/ ), page.locator( '#install-plugin-submit' ).click() ] );
	await expectIconFromBucket( page );
} );

test( 'a plugin uploaded as a zip installs, and the zip is left neither in the bucket nor on disk', async ( { page } ) => {
	shell( `rm -rf /var/www/html/wp-content/plugins/${ ZIP_PLUGIN }` );
	await page.goto( '/wp-admin/plugin-install.php?tab=upload' );
	await page.locator( '#pluginzip' ).setInputFiles( path.resolve( __dirname, '../..', ZIP ) );
	await Promise.all( [ page.waitForURL( /update\.php\?action=upload-plugin/ ), page.locator( '#install-plugin-submit' ).click() ] );
	await expect( page.locator( '.wrap' ) ).toContainText( 'Plugin installed successfully.' );
	expect( shell( `test -f /var/www/html/wp-content/plugins/${ ZIP_PLUGIN }/${ ZIP_PLUGIN }.php && echo installed` ) ).toBe( 'installed' );
	expect( Object.keys( await bucketObjects() ).filter( ( key ) => key.endsWith( '.zip' ) ) ).toEqual( [] );
	expect( localUploads().filter( ( file ) => file.endsWith( '.zip' ) ) ).toEqual( [] );
} );
