module.exports = {
	content: [
		'./assets/js/**/*.{js,jsx,ts,tsx}',
		'./includes/**/*.php',
		'./blocks/**/*.php',
		'./*.php',
	],
	theme: {
		extend: {
			aspectRatio: {
				'4/3': '4 / 3',
				'3/2': '3 / 2',
				golden: '1.618 / 1',
			},
		},
	},
};
