function initLine(row)
{
	var removeBtn = row.querySelector('button[name="remove_line"]');
	removeBtn.onclick = () => {
		var count = $('#accounts-list tbody tr').length;

		if (count <= 1) {
			if (confirm('Ne créer aucun compte bancaire ?')) {
				$('#accounts-list').remove();
				g.toggle('#no_accounts_msg', true);
				return true;
			}
			return false;
		}

		row.parentNode.removeChild(row);
	};
}

if ($('#accounts-list')) {
	$('#accounts-list tbody tr').forEach(initLine);

	// Add row "plus" button
	$('#accounts-list tfoot button')[0].onclick = () => {
		let lines = $('#accounts-list tbody tr');
		var line = lines[lines.length - 1];
		var n = line.cloneNode(true);

		// Reset label and reference
		n.querySelectorAll('input').forEach((i) => {
			i.value = '';
		})

		line.parentNode.appendChild(n);
		initLine(n);
	};
}

if (c = document.forms[0].country) {
	function changeCountry() {
		// Unselect chart
		if (chart = document.querySelector('input[name="chart"]:checked')) {
			if (chart.value.substr(0, 2).toLowerCase() !== c.value.toLowerCase()) {
				chart.checked = false;
			}
		}

		g.toggle('.chart', c.value);
		g.toggle('.charts-FR, .charts-BE, .charts-CH', false);
		g.toggle('.charts-' + c.value, true);
		changeChart();
	}

	$('input[name=country]').forEach(i => i.onchange = changeCountry);
	changeCountry();

	function changeChart() {
		var chart = document.forms[0].chart;
		var selected_chart = chart.value;
		var is_official = official_charts.includes(selected_chart);

		g.toggle('.submit', selected_chart);
		g.toggle('.community-chart', selected_chart && !is_official);

	}

	$('input[name=chart]').forEach(i => i.onchange = changeChart);
}
