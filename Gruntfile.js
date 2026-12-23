module.exports = function( grunt ) {
	require( 'load-grunt-tasks' )( grunt );

	const copyFiles = [
		'**', // include everything
		'!node_modules/**', // exclude node_modules
		'!.wordpress-org/**', // exclude WordPress.org SVN assets (banners/icons/screenshots) - not part of the installable plugin
		'!.git/**', // exclude git directory
		'!.gitignore', // exclude git config
		'!.distignore', // exclude distignore file itself
		'!assets/css/**', // exclude source assets/css
		'!assets/js/**', // exclude source assets/js
		'!assets/build/**/*.map',
		'!vendor/**', // development tools only; the plugin loads nothing from vendor
		'!cypress/**', // exclude Cypress tests
		'!tests/**', // exclude unit tests
		'!build/**', // exclude build output
		'!package.json', // exclude lock files
		'!package-lock.json', // exclude lock files
		'!composer.json', // exclude composer manifest
		'!composer.lock',
		'!CLAUDE.md', // exclude AI assistant instructions
		'!AGENTS.md', // exclude AI assistant instructions
		'!*.config.js', // exclude config files used only for development
		'!Gruntfile.js', // exclude this build file
		'!webpack.config.js',
		'!babel.config.js',
		'!postcss.config.js',
		'!tailwind.config.js',
		'!cypress.config.js',
		'!phpcs.xml.dist', // exclude linting configs
		'!phpstan.neon.dist',
		'!phpunit.xml.dist',
		'!**/*.map', // exclude source maps
		'!**/.DS_Store', // exclude macOS metadata
		'!**/*.tmp', // exclude temporary files
		'!.phpcs-cache.json', // exclude phpcs cache
		'!clean-errors.txt',
	];

	const excludeCopyFilesPro = copyFiles.slice( 0 ).concat( [ '!changelog.txt' ] );

	// Project configuration
	grunt.initConfig( {
		pkg: grunt.file.readJSON( 'package.json' ),

		// Clean task to remove temporary files and previous builds
		clean: {
			temp: {
				src: [ '**/*.tmp', '**/.afpDeleted*', '**/.DS_Store' ],
				dot: true,
				filter: 'isFile',
			},
			// Clean all build directories in assets folder and subfolders
			assets: {
				src: [
					'build/**', // All build directories in assets
				],
			},
			folder_v2: [ 'build/**' ],
			// Unzipped package folder only; finished ZIPs are kept
			staging: [ 'build/<%= pkg.name %>/**' ],
		},

		// Check text domain for WordPress i18n
		checktextdomain: {
			options: {
				text_domain: 'rentnest-core',
				keywords: [
					'__:1,2d',
					'_e:1,2d',
					'_x:1,2c,3d',
					'esc_html__:1,2d',
					'esc_html_e:1,2d',
					'esc_html_x:1,2c,3d',
					'esc_attr__:1,2d',
					'esc_attr_e:1,2d',
					'esc_attr_x:1,2c,3d',
					'_ex:1,2c,3d',
					'_n:1,2,4d',
					'_nx:1,2,4c,5d',
					'_n_noop:1,2,3d',
					'_nx_noop:1,2,3c,4d',
				],
			},
			files: {
				src: [
					'includes/**/*.php',
					'blocks/**/*.php',
					'*.php',
				],
				expand: true,
			},
		},

		// Copy task for pro version
		copy: {
			pro: {
				// Dotfiles are skipped by default, which keeps .claude, .opencode and lint configs out
				files: [ {
					expand: true,
					src: excludeCopyFilesPro,
					dest: 'build/<%= pkg.name %>/',
				} ],
			},
		},

		// Compress task to create ZIP
		compress: {
			pro: {
				options: {
					mode: 'zip',
					archive: './build/<%= pkg.name %>-<%= pkg.version %>.zip',
				},
				expand: true,
				cwd: 'build/<%= pkg.name %>/',
				src: [ '**/*' ], // .wordpress-org is never copied into build/ in the first place, so no need to re-include it here
				dest: '<%= pkg.name %>/',
			},
		},

		// Search task configuration (if needed)
		search: {
			version: {
				files: {
					src: [ '*.php', 'includes/**/*.php', 'blocks/**/*.php' ],
				},
				options: {
					searchString: /Version:\s*(\d+\.\d+\.\d+)/,
					logFormat: 'console',
				},
			},
		},
	} );

	// Register tasks
	grunt.registerTask( 'version-compare', [ 'search:version' ] );
	grunt.registerTask( 'finish', function() {
		const json = grunt.file.readJSON( 'package.json' );
		const file = `./build/${ json.name }-${ json.version }.zip`;
		grunt.log.writeln( `Process finished. ZIP created: ${ file }` );
		grunt.log.writeln( '----------' );
	} );

	// Build task
	grunt.registerTask( 'build', [
		'checktextdomain',
		'clean:staging',
		'copy:pro',
		'compress:pro',
		'clean:staging',
		'finish',
	] );

	// Pre-build clean task
	grunt.registerTask( 'preBuildClean', [
		'clean:temp',
		'clean:assets',
		'clean:folder_v2',
	] );

	// release task
	grunt.registerTask( 'release', [ 'preBuildClean', 'build' ] );
};
