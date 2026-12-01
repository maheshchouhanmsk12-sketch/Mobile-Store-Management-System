<h1>Welcome to <?php echo $_settings->info('name') ?></h1>
<hr>
<div class="row">
          <div class="col-12 col-sm-6 col-md-3">
            <div class="info-box">
              <span class="info-box-icon bg-maroon elevation-1"><i class="fas fa-mobile-alt"></i></span>

              <div class="info-box-content">
                <span class="info-box-text">Total Stocks</span>
                <span class="info-box-number">
                  <?php 
                    $inv = 0;
                    $sales = 0;
                    if(isset($conn) && $conn instanceof mysqli){
                      $invQry = @$conn->query("SELECT sum(quantity) as total FROM inventory ");
                      if($invQry && $invQry instanceof mysqli_result){
                        $invRow = $invQry->fetch_assoc();
                        $inv = (float)($invRow['total'] ?? 0);
                      }
                      $salesQry = @$conn->query("SELECT sum(quantity) as total FROM order_list where order_id in (SELECT order_id FROM sales) ");
                      if($salesQry && $salesQry instanceof mysqli_result){
                        $salesRow = $salesQry->fetch_assoc();
                        $sales = (float)($salesRow['total'] ?? 0);
                      }
                    }
                    echo number_format($inv - $sales);
                  ?>
                  <?php ?>
                </span>
              </div>
              <!-- /.info-box-content -->
            </div>
            <!-- /.info-box -->
          </div>
          <!-- /.col -->
          <div class="col-12 col-sm-6 col-md-3">
            <div class="info-box mb-3">
              <span class="info-box-icon bg-purple elevation-1"><i class="fas fa-th-list"></i></span>

              <div class="info-box-content">
                <span class="info-box-text">Pending Orders</span>
                <span class="info-box-number">
                  <?php 
                    $pending = 0;
                    if(isset($conn) && $conn instanceof mysqli){
                      $pendingQry = @$conn->query("SELECT count(id) as total FROM `orders` where status = '0' ");
                      if($pendingQry && $pendingQry instanceof mysqli_result){
                        $pendingRow = $pendingQry->fetch_assoc();
                        $pending = (float)($pendingRow['total'] ?? 0);
                      }
                    }
                    echo number_format($pending);
                  ?>
                </span>
              </div>
              <!-- /.info-box-content -->
            </div>
            <!-- /.info-box -->
          </div>
          <!-- /.col -->

          <!-- fix for small devices only -->
          <div class="clearfix hidden-md-up"></div>

          <div class="col-12 col-sm-6 col-md-3">
            <div class="info-box mb-3">
              <span class="info-box-icon bg-success elevation-1"><i class="fas fa-shopping-cart"></i></span>

              <div class="info-box-content">
                <span class="info-box-text">Total Sales Today</span>
                <span class="info-box-number">
                <?php 
                    $salesToday = 0;
                    if(isset($conn) && $conn instanceof mysqli){
                      $salesTodayQry = @$conn->query("SELECT sum(amount) as total FROM `orders` where date(date_created) = '".date('Y-m-d')."' ");
                      if($salesTodayQry && $salesTodayQry instanceof mysqli_result){
                        $salesTodayRow = $salesTodayQry->fetch_assoc();
                        $salesToday = (float)($salesTodayRow['total'] ?? 0);
                      }
                    }
                    echo number_format($salesToday);
                  ?>
                </span>
              </div>
              <!-- /.info-box-content -->
            </div>
            <!-- /.info-box -->
          </div>
        </div>
<div class="container">
  <?php 
    $files = array();
      $fopen = scandir(base_app.'uploads/banner');
      foreach($fopen as $fname){
        if(in_array($fname,array('.','..')))
          continue;
        $files[]= validate_image('uploads/banner/'.$fname);
      }
  ?>
  <div id="tourCarousel"  class="carousel slide" data-ride="carousel" data-interval="3000">
      <div class="carousel-inner h-100">
          <?php foreach($files as $k => $img): ?>
          <div class="carousel-item  h-100 <?php echo $k == 0? 'active': '' ?>">
              <img class="d-block w-100  h-100" style="object-fit:contain" src="<?php echo $img ?>" alt="">
          </div>
          <?php endforeach; ?>
      </div>
      <a class="carousel-control-prev" href="#tourCarousel" role="button" data-slide="prev">
          <span class="carousel-control-prev-icon" aria-hidden="true"></span>
          <span class="sr-only">Previous</span>
      </a>
      <a class="carousel-control-next" href="#tourCarousel" role="button" data-slide="next">
          <span class="carousel-control-next-icon" aria-hidden="true"></span>
          <span class="sr-only">Next</span>
      </a>
  </div>
</div>
