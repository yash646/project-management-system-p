<?php
// update_progress.php
// Requires ../includes/db.php to create a mysqli connection named $conn.

include '../includes/db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Database connection is not available. Check ../includes/db.php.');
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    die('Invalid project ID.');
}

/* ---------------------------------------------------------
   Get project details
--------------------------------------------------------- */
$projectSql = "
    SELECT
        projects.*,
        CONCAT_WS(', ',
            NULLIF(employee.lastname, ''),
            TRIM(CONCAT_WS(' ', employee.firstname, employee.midname))
        ) AS name,
        projects.io AS stats
    FROM projects
    LEFT JOIN project_team
        ON projects.tid = project_team.tid
    LEFT JOIN employee
        ON project_team.eid = employee.eid
    WHERE projects.project_id = ?
    LIMIT 1
";

$projectStmt = $conn->prepare($projectSql);
if (!$projectStmt) {
    die('Project query failed: ' . htmlspecialchars($conn->error));
}
$projectStmt->bind_param('i', $id);
$projectStmt->execute();
$projectResult = $projectStmt->get_result();
$row = $projectResult->fetch_assoc();
$projectStmt->close();

if (!$row) {
    die('Project not found.');
}

/* ---------------------------------------------------------
   Get project divisions and their total progress.
   IMPORTANT FIX: use total_progress instead of the undefined
   $count variable. This removes the Undefined variable warning.
--------------------------------------------------------- */
$divisionSql = "
    SELECT
        pp.pp_id,
        pp.project_id,
        pd.division,
        COALESCE(SUM(pr.progress), 0) AS total_progress
    FROM project_partition AS pp
    INNER JOIN project_division AS pd
        ON pp.pd_id = pd.pd_id
    LEFT JOIN project_progress AS pr
        ON pr.pp_id = pp.pp_id
    WHERE pp.project_id = ?
    GROUP BY pp.pp_id, pp.project_id, pd.division
    ORDER BY pd.division
";

$divisionStmt = $conn->prepare($divisionSql);
if (!$divisionStmt) {
    die('Division query failed: ' . htmlspecialchars($conn->error));
}
$divisionStmt->bind_param('i', $id);
$divisionStmt->execute();
$divisionResult = $divisionStmt->get_result();

$divisions = [];
$chartData = [];
$totalDivisionProgress = 0;

while ($division = $divisionResult->fetch_assoc()) {
    $progressValue = (float) $division['total_progress'];
    $division['total_progress'] = $progressValue;
    $divisions[] = $division;

    $totalDivisionProgress += $progressValue;

    // FIX: $count was never declared. Compare the actual
    // calculated progress value for this division.
    $barColor = ($progressValue <= 50)
        ? 'rgba(251, 159, 118, 0.53)'
        : 'rgba(120, 151, 239, 0.53)';

    $chartData[] = [
        'progress' => $progressValue,
        'name'     => ucfirst((string) $division['division']),
        'color'    => $barColor
    ];
}
$divisionStmt->close();

$divisionCount = count($divisions);
$averageProgress = ($divisionCount > 0)
    ? round($totalDivisionProgress / $divisionCount)
    : 0;

$chartData[] = [
    'progress' => $averageProgress,
    'name'     => 'Total',
    'color'    => 'rgba(0, 241, 5, 0.39)'
];

$chartJson = json_encode(
    $chartData,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);

if ($chartJson === false) {
    $chartJson = '[]';
}

/* ---------------------------------------------------------
   Project type and status labels
--------------------------------------------------------- */
$projectTypes = [
    '1' => 'Building',
    '2' => 'House',
    '3' => 'Highways',
    '4' => 'Grandstand',
    '5' => 'Covered Court'
];

$projectType = $projectTypes[(string) $row['proposed_project']] ?? 'N/A';

$statusLabels = [
    '1' => 'On going',
    '2' => 'Finished',
    '3' => 'Canceled'
];

$projectStatus = $statusLabels[(string) $row['stats']] ?? 'N/A';
?>

<style>
.control-label {
    text-transform: capitalize;
}
.project-details .row {
    margin-bottom: 8px;
}
.project-image {
    max-width: 200px;
    width: 100%;
    height: 230px;
    object-fit: cover;
}
.chartdiv {
    width: 100%;
    height: 400px;
}
</style>

<div class="col-md-12">
    <br>
    <hr style="border-bottom:1px solid grey">
</div>

<div class="col-md-12">
    <div class="panel panel-default">
        <div class="panel-body">

            <div class="col-md-4 project-details">
                <center>
                    <img
                        class="project-image"
                        src="../images/<?php echo htmlspecialchars((string) $row['site_pic']); ?>"
                        alt="Project image"
                    >
                </center>
                <br>

                <div class="row">
                    <div class="col-sm-4 text-right">
                        <label class="control-label" style="font-size:15px !important">Project Name:</label>
                    </div>
                    <div class="col-sm-8 text-left">
                        <label class="control-label" style="font-size:18px !important">
                            <?php echo htmlspecialchars((string) $row['project']); ?>
                        </label>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-4 text-right">
                        <label class="control-label">Start Date:</label>
                    </div>
                    <div class="col-sm-8 text-left">
                        <label class="control-label">
                            <?php echo !empty($row['start_date']) ? date('F d, Y', strtotime($row['start_date'])) : 'N/A'; ?>
                        </label>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-4 text-right">
                        <label class="control-label">Deadline:</label>
                    </div>
                    <div class="col-sm-8 text-left">
                        <label class="control-label">
                            <?php echo !empty($row['deadline']) ? date('F d, Y', strtotime($row['deadline'])) : 'N/A'; ?>
                        </label>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-4 text-right">
                        <label class="control-label">Location:</label>
                    </div>
                    <div class="col-sm-8 text-left">
                        <label class="control-label">
                            <?php echo htmlspecialchars((string) $row['location']); ?>
                        </label>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-4 text-right">
                        <label class="control-label">Project Cost:</label>
                    </div>
                    <div class="col-sm-8 text-left">
                        <label class="control-label">
                            <?php echo htmlspecialchars((string) $row['overall_cost']) . ' Php.'; ?>
                        </label>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-4 text-right">
                        <label class="control-label">Foreman:</label>
                    </div>
                    <div class="col-sm-8 text-left">
                        <label class="control-label">
                            <?php echo htmlspecialchars((string) ($row['name'] ?? '')); ?>
                        </label>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-4 text-right">
                        <label class="control-label">Project Type:</label>
                    </div>
                    <div class="col-sm-8 text-left">
                        <label class="control-label">
                            <?php echo htmlspecialchars($projectType); ?>
                        </label>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-4 text-right">
                        <label class="control-label">Project Status:</label>
                    </div>
                    <div class="col-sm-8 text-left">
                        <label class="control-label">
                            <?php echo htmlspecialchars($projectStatus); ?>
                        </label>
                    </div>
                </div>

                <br><br>

                <center>
                    <h4><b>-- New Progress --</b></h4>
                </center>

                <form
                    action="../forms/add_forms.php?action=progress"
                    method="POST"
                    enctype="multipart/form-data"
                >
                    <input type="hidden" name="id" value="<?php echo $id; ?>">

                    <div class="row">
                        <div class="col-sm-4 text-right">
                            <label for="div" class="control-label">Division:</label>
                        </div>
                        <div class="col-sm-8">
                            <select name="div" id="div" class="form-control" required>
                                <option value="" selected disabled>SELECT DIVISION</option>
                                <?php foreach ($divisions as $division): ?>
                                    <?php if ($division['total_progress'] < 100): ?>
                                        <option value="<?php echo (int) $division['pp_id']; ?>">
                                            <?php echo htmlspecialchars(ucwords((string) $division['division'])); ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <br>

                    <div class="row">
                        <div class="col-sm-4 text-right">
                            <label for="prog" class="control-label">Progress:</label>
                        </div>
                        <div class="col-sm-7">
                            <input
                                type="number"
                                class="form-control text-right"
                                min="0"
                                max="100"
                                step="0.01"
                                name="prog"
                                id="prog"
                                oninput="validate_prog()"
                                required
                            >
                        </div>
                        <div class="col-sm-1 text-left">
                            <label class="control-label">%</label>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-sm-4"></div>
                        <div class="col-sm-8" id="validation"></div>
                    </div>

                    <br>

                    <div class="row">
                        <div class="col-sm-4 text-right">
                            <label for="image" class="control-label">Image:</label>
                        </div>
                        <div class="col-sm-8">
                            <input type="file" name="image" id="image" class="form-control" accept="image/*" required>
                        </div>
                    </div>

                    <br>

                    <div class="row">
                        <div class="col-sm-4"></div>
                        <div class="col-sm-8">
                            <button type="submit" id="btn_save" class="btn btn-sm btn-info">
                                <i class="fa fa-save"></i> Save
                            </button>
                            <button type="reset" class="btn btn-sm btn-default">
                                <i class="fa fa-refresh"></i> Cancel
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <div class="col-md-8">
                <div class="row">
                    <div class="col-sm-12" id="progress2">
                        <center><h5><b>-- Project Progress --</b></h5></center>

                        <div
                            class="chartdiv"
                            id="chartdiv<?php echo $id; ?>"
                        ></div>
                    </div>
                </div>

                <br>

                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th class="col-sm-2 text-center"></th>
                            <th class="col-sm-2 text-center">Division</th>
                            <th class="text-center" style="width:1% !important">Progress</th>
                            <th class="col-sm-1 text-center">Date Updated</th>
                            <th class="col-sm-1 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $progressSql = "
                            SELECT
                                project_progress.*,
                                project_partition.project_id,
                                project_division.division
                            FROM project_progress
                            INNER JOIN project_partition
                                ON project_progress.pp_id = project_partition.pp_id
                            LEFT JOIN project_division
                                ON project_partition.pd_id = project_division.pd_id
                            WHERE project_partition.project_id = ?
                            ORDER BY project_progress.date_added DESC
                        ";

                        $progressStmt = $conn->prepare($progressSql);
                        if (!$progressStmt) {
                            echo '<tr><td colspan="5">Unable to load progress records.</td></tr>';
                        } else {
                            $progressStmt->bind_param('i', $id);
                            $progressStmt->execute();
                            $progressResult = $progressStmt->get_result();

                            if ($progressResult->num_rows > 0):
                                while ($row2 = $progressResult->fetch_assoc()):
                        ?>
                                    <tr>
                                        <td>
                                            <center>
                                                <img
                                                    src="../images/<?php echo htmlspecialchars((string) ($row2['partition_img'] ?? '')); ?>"
                                                    width="100"
                                                    height="100"
                                                    alt="Progress image"
                                                    style="object-fit:cover"
                                                >
                                            </center>
                                        </td>
                                        <td><?php echo htmlspecialchars(ucwords((string) ($row2['division'] ?? ''))); ?></td>
                                        <td><?php echo htmlspecialchars((string) $row2['progress']); ?>%</td>
                                        <td>
                                            <?php
                                            echo !empty($row2['date_added'])
                                                ? date('F d, Y', strtotime($row2['date_added']))
                                                : 'N/A';
                                            ?>
                                        </td>
                                        <td>
                                            <center>
                                                <a href="#progess<?php echo (int) $row2['prog_id']; ?>" data-toggle="modal">
                                                    <i class="fa fa-pencil"></i> Edit
                                                </a>
                                            </center>
                                        </td>
                                    </tr>
                                    <?php include '../includes/update_modals.php'; ?>
                        <?php
                                endwhile;
                            else:
                        ?>
                                <tr>
                                    <td colspan="5"><center>No Data yet.</center></td>
                                </tr>
                        <?php
                            endif;
                            $progressStmt->close();
                        }
                        ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</div>

<!-- AmCharts and jQuery should already be loaded by your main layout. -->
<script>
function validate_prog() {
    var divisionId = $('#div').val();
    var progress = $('#prog').val();

    if (!divisionId || progress === '') {
        $('#validation').html('');
        return;
    }

    $.ajax({
        url: 'validate_progress.php',
        type: 'GET',
        data: {
            id: divisionId,
            prog: progress
        },
        success: function (html) {
            $('#validation').html(html);
        },
        error: function () {
            $('#validation').html(
                '<span class="text-danger">Unable to validate progress. Please try again.</span>'
            );
        }
    });
}

jQuery(document).ready(function () {
    var chartElementId = 'chartdiv<?php echo $id; ?>';

    if (typeof AmCharts === 'undefined') {
        console.error('AmCharts library is not loaded.');
        return;
    }

    AmCharts.makeChart(chartElementId, {
        type: 'serial',
        theme: 'none',
        dataProvider: <?php echo $chartJson; ?>,
        title: 'Project Progress',
        valueAxes: [{
            axisAlpha: 0,
            position: 'left',
            title: 'Progress (%)',
            minimum: 0,
            maximum: 100
        }],
        startDuration: 1,
        graphs: [{
            balloonText: "<b style='text-transform:capitalize'>[[name]]: [[value]]%</b>",
            colorField: 'color',
            fillAlphas: 0.9,
            lineAlpha: 0.2,
            type: 'column',
            valueField: 'progress',
            labelText: '[[progress]]%',
            labelPosition: 'inside'
        }],
        chartCursor: {
            categoryBalloonEnabled: false,
            cursorAlpha: 0,
            zoomable: false
        },
        categoryField: 'name',
        categoryAxis: {
            gridPosition: 'start',
            labelRotation: 50,
            title: 'Divisions'
        },
        export: {
            enabled: true
        }
    });
});
</script>
