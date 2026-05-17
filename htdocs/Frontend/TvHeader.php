<?php
// Header component for SeQueueR
?>

<header id="tvHeader" class="bg-white border-b border-gray-200 sm:border-gray-300 sticky top-0 z-50 transition-all duration-300 ease-in-out overflow-hidden">
    <div class="px-4 sm:px-6 md:px-8 lg:px-10 xl:px-12 2xl:px-16 max-w-[1920px] mx-auto py-2 sm:py-2.5 md:py-3">
        <div class="flex flex-col lg:flex-row items-center justify-between gap-2 sm:gap-3 md:gap-4">
            <!-- Left: Logo aligned with NOW SERVING -->
            <div class="flex-1 lg:flex-[7] flex items-center w-full lg:w-auto">
                <a href=" https://qmscharlie.byethost5.com/index.php" class="flex items-center hover:opacity-80 transition-opacity">
                    <img alt="University of Cebu Student Affairs circular seal" class="h-8 w-8 sm:h-10 sm:w-10 md:h-12 md:w-12 rounded-full object-cover" src="/Frontend/Assests/SAO.png"/>
                    <div class="ml-2 sm:ml-3 md:ml-4 text-left">
                        <h1 class="text-blue-900 font-bold text-sm sm:text-base md:text-lg lg:text-xl -mb-0.5 sm:-mb-1">
                            SeQueueR
                        </h1>
                        <p class="text-gray-600 text-xs sm:text-sm">
                            UC Student Affairs
                        </p>
                    </div>
                </a>
            </div>
            <!-- Right: Time aligned with Next in Queue -->
            <div class="w-full lg:flex-[2.5] lg:flex lg:justify-end">
                <div class="text-blue-900 text-left lg:text-right w-full lg:w-auto">
                    <div id="tvTime" class="font-bold text-base sm:text-lg md:text-xl">--:-- --</div>
                    <div id="tvDate" class="text-xs sm:text-sm">--</div>
                </div>
            </div>
        </div>
    </div>
</header>

<script>
  (function updateClock() {
    const timeEl = document.getElementById('tvTime');
    const dateEl = document.getElementById('tvDate');
    if (timeEl && dateEl) {
      const now = new Date();
      timeEl.textContent = now.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
      dateEl.textContent = now.toLocaleDateString(undefined, { weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' });
    }
    setTimeout(updateClock, 1000);
  })();

</script>


