<?php

namespace Database\Seeders;

use App\Enums\ApplicationStage;
use App\Enums\ApprovalMethod;
use App\Enums\JobCategory;
use App\Enums\JobStatus;
use App\Enums\PayType;
use App\Enums\Reason;
use App\Models\Application;
use App\Models\Comment;
use App\Models\Job;
use App\Models\Location;
use App\Models\Review;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Locations plus demo data for local development.
 *
 * Demo logins, password Password123 for all:
 *   employer@example.com   Rosli Hassan, Contract Entity (business)
 *   employer2@example.com  Aisyah Rahman, Contract Entity (individual)
 *   worker@example.com     Nurul Aina, Gig Worker
 *   worker2@example.com    Hafiz Kamal, Gig Worker
 *
 * Every date is counted from the day of seeding. Every record follows the
 * same rules as the app, so nothing here could not have been made by hand.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call(LocationSeeder::class);

        $password = Hash::make('Password123');

        $employer = User::factory()->business('Kopitiam Jasin Enterprise')->create([
            'name' => 'Rosli Hassan', 'email' => 'employer@example.com',
            'password' => $password, 'phone_number' => '012-3456789',
        ]);
        $employer2 = User::factory()->contractEntity()->create([
            'name' => 'Aisyah Rahman', 'email' => 'employer2@example.com',
            'password' => $password, 'phone_number' => '017-2223344',
        ]);
        $worker = User::factory()->gigWorker()->create([
            'name' => 'Nurul Aina', 'email' => 'worker@example.com',
            'password' => $password, 'phone_number' => '013-9876543',
        ]);
        $worker->gigWorker()->update([
            'bio' => 'Final year student at UiTM Jasin. I have worked as a part-time barista and event crew, and I design posters on the side. Free on weekends and most evenings.',
        ]);
        $worker2 = User::factory()->gigWorker()->create([
            'name' => 'Hafiz Kamal', 'email' => 'worker2@example.com',
            'password' => $password, 'phone_number' => '019-5556677',
        ]);
        $worker2->gigWorker()->update([
            'bio' => 'Diploma student with my own motorcycle. I have done food delivery, warehouse packing and kenduri work. Always on time.',
        ]);

        // Open listings that appear in search.
        $open = [
            [$employer, 'Event crew for wedding reception', JobCategory::Event, 'Melaka Tengah', 120, PayType::Daily, 5, 1,
                "Our kopitiam is catering a wedding reception for about 400 guests at a dewan in Melaka Tengah.\n\n"
                ."You will set up tables and chairs in the morning, serve food and drinks during the event, then help clear up. Work is from 9 AM to 6 PM with lunch provided.\n\n"
                .'Please wear black pants and closed shoes. We provide the crew shirt.'],
            [$employer, 'Cafe kitchen helper', JobCategory::FoodAndBeverage, 'Jasin', 10, PayType::Hourly, 3, 4,
                "Our kopitiam needs an extra pair of hands in the kitchen for the breakfast and lunch rush.\n\n"
                ."You will wash and cut vegetables, plate simple dishes, keep the kitchen clean and wash dishes. The shift is 7 AM to 2 PM. No experience needed, we will show you on the first day.\n\n"
                .'A food handler certificate is a plus but not required.'],
            [$employer, 'Pasar malam stall helper', JobCategory::Retail, 'Alor Gajah', 80, PayType::Daily, 7, 2,
                "Help run our kopitiam's stall at two pasar malam around Alor Gajah, one each night. We sell packed kopi powder, kaya and kuih.\n\n"
                ."You will help set up the canopy, arrange stock, serve customers and take cash or DuitNow payments. Work is from 4 PM until the market closes, around 11 PM.\n\n"
                .'You should be comfortable talking to customers in Malay.'],
            [$employer, 'Packer for online kopi orders', JobCategory::Delivery, 'Klang', 11, PayType::Hourly, 10, 5,
                "Our kopitiam sells kopi powder and kaya online, and Klang Valley orders go out from our small store in Klang.\n\n"
                ."You will pack orders, print and stick the shipping labels, and drop the parcels at the courier counter next door each evening. The shift is 10 AM to 7 PM with a one-hour break, and you will lift boxes of up to 10 kg.\n\n"
                .'No experience needed. Please bring your IC on the first day.'],
            [$employer2, 'SPM Mathematics tutor, four sessions', JobCategory::Tutoring, 'Jasin', 200, PayType::Fixed, 4, 14,
                "Looking for a tutor to help my younger brother revise for his SPM Mathematics paper.\n\n"
                ."Four two-hour sessions at our family house in Jasin over two weeks, on days that suit you. He is weakest in algebra and graphs of functions, so please focus on past-year questions.\n\n"
                .'You should have at least an A- in SPM Mathematics. The fixed pay covers all four sessions.'],
            [$employer2, 'House cleaning after renovation', JobCategory::Cleaning, 'Johor Bahru', 350, PayType::Fixed, 6, 1,
                "My grandparents' house in Johor Bahru has just been renovated and needs a full clean before they move back in.\n\n"
                ."It is a single-storey house with three rooms, a kitchen and two bathrooms. Dust everything, wipe the windows and fittings, mop the floors and clear the leftover plastic and boxes.\n\n"
                .'Cleaning supplies and lunch are provided. The fixed pay covers the whole house.'],
            [$employer2, 'Data entry for home business orders', JobCategory::DataEntryAdmin, 'W.P. Kuala Lumpur', 15, PayType::Hourly, 2, 3,
                "I sell home-cooked dinner boxes and need about 800 past orders typed from my order books into a Google Sheet.\n\n"
                ."Each row needs the date, customer, items and total. Meet me once in Kuala Lumpur to collect the books, then work from home and send the sheet back each evening. Expect about 4 to 5 hours of work a day.\n\n"
                .'You need your own laptop and should type quickly and carefully.'],
            [$employer2, 'Wedding card and signage design', JobCategory::DesignDigital, 'Seremban', 450, PayType::Fixed, 1, 10,
                "My sister is getting married in Seremban and we need a wedding card and matching signs for the hall.\n\n"
                ."The card is A5, two sides, in Malay. The signs are a welcome board, a table plan and a photo corner sign. Please show me two card ideas first, then we pick one and you finish the rest in the same style.\n\n"
                .'Send the final files as PDF and PNG, ready to print. Please mention a few past designs when you apply.'],
            [$employer2, 'Dinner box delivery rider, evening shift', JobCategory::Delivery, 'Petaling', 12, PayType::Hourly, 8, 6,
                "I cook and sell dinner boxes from home in Petaling Jaya and need a rider from 6 PM to 10 PM.\n\n"
                ."You need your own motorcycle, a valid licence and a phone with mobile data. I will give you a delivery bag and RM 10 a night for fuel on top of the hourly pay.\n\n"
                .'Most customers are within 5 km of my house.'],
            [$employer, 'Promoter for kopi tasting booth', JobCategory::Event, 'Petaling', 150, PayType::Daily, 12, 3,
                "Our kopitiam has a booth at a local food fair in a shopping mall in Petaling Jaya, and we need a promoter for all three days.\n\n"
                ."You will greet shoppers, hand out kopi samples, explain our products and help with sales. We show you everything on the first morning. Work is from 10 AM to 8 PM with two breaks.\n\n"
                .'You should be confident speaking Malay and English. An apron and lunch are provided.'],
        ];

        $jobs = [];
        foreach ($open as [$owner, $title, $category, $district, $pay, $payType, $startsIn, $days, $description]) {
            $jobs[$title] = $this->job($owner, $title, $category, $district, $pay, $payType, $startsIn, $days, $description);
        }

        // Factory applications are three days old, so a job with applicants was posted before that.
        $jobs['Event crew for wedding reception']->forceFill(['created_at' => now()->subDays(4)])->save();

        // Two applicants waiting for a decision on one open job.
        $applicants = [
            [$worker, 'I have worked at weddings before as event crew, so I know the setup and serving routine. I can work the full day.'],
            [$worker2, 'I helped at three kenduri this year, mostly setting up and serving food. I have my own transport to the dewan.'],
        ];
        foreach ($applicants as [$applicant, $message]) {
            Application::factory()->for($jobs['Event crew for wedding reception'])->for($applicant, 'worker')->create([
                'message' => $message,
            ]);
        }

        // Reasons: one applicant withdrew and one was rejected. Both jobs stay open.
        $jobs['Packer for online kopi orders']->forceFill(['created_at' => now()->subDays(4)])->save();
        Application::factory()->for($jobs['Packer for online kopi orders'])->for($worker, 'worker')->create([
            'message' => 'I packed orders for an online shop last semester and can lift the boxes without a problem.',
            'stage' => ApplicationStage::Withdrawn,
            'ended_at' => now()->subDays(2),
            'end_reason' => Reason::TooFar,
        ]);
        $jobs['Wedding card and signage design']->forceFill(['created_at' => now()->subDays(4)])->save();
        Application::factory()->for($jobs['Wedding card and signage design'])->for($worker2, 'worker')->create([
            'message' => 'I have not designed a wedding card before, but I can use Canva and I learn quickly.',
            'stage' => ApplicationStage::Rejected,
            'ended_at' => now()->subDays(2),
            'end_reason' => Reason::ExperienceNotSuitable,
        ]);

        // Accepted and not started yet, so the Contract Entity can still cancel it.
        $moving = $this->job($employer2, 'Helper for moving house', JobCategory::Other, 'Seremban', 130, PayType::Fixed, 4, 1,
            "My parents are moving to a new house in Seremban and need one strong helper for the day.\n\n"
            ."You will carry boxes and light furniture to the lorry and into the new house, about 3 km away. We start at 8 AM and should be done by 3 PM. The lorry and driver are arranged.\n\n"
            .'Lunch and drinks are provided. Please wear closed shoes.', postedDaysAgo: 4);
        Application::factory()->accepted()->for($moving)->for($worker2, 'worker')->create([
            'message' => 'I pack and lift boxes at a warehouse on weekends, so this is work I am used to. I can be there at 8 AM.',
        ]);

        // In progress: one Finish job click was answered Not finished, and the worker has clicked again.
        $poster = $this->job($employer, 'Poster design for kopitiam promotion', JobCategory::DesignDigital, 'Jasin', 180, PayType::Fixed, -2, 7,
            "We need an A3 poster for our new breakfast set promotion, to put up at the shop and post on Facebook.\n\n"
            ."It should show three breakfast sets with photos and prices, our logo, opening hours and address. We will send the photos and menu details after you are accepted.\n\n"
            .'Please send the poster as PDF and PNG.', postedDaysAgo: 4);
        $contract = Application::factory()->accepted()->for($poster)->for($worker, 'worker')->create([
            'message' => 'I am a graphic design student and have made posters for my college club and a local bakery. I can send the first draft within two days.',
        ]);
        $this->submit($contract, 'poster-draft-1.png', 'First draft of the poster, A3 size. Let me know what you would like to change.', now()->subDay());
        $answer = new Comment(['body' => 'Please make the price bigger and use our logo colours.']);
        $answer->return_reason = Reason::NotAsDescribed;
        $answer->application_id = $contract->id;
        $answer->user_id = $employer->id;
        $answer->created_at = now()->subHours(12);
        $answer->save();
        $this->submit($contract, 'poster-draft-2.png', 'Second draft with the bigger prices and your logo colours.', now()->subHour());
        $contract->forceFill(['worker_finished_at' => now()->subHour()])->save();

        // Completed and ready for feedback from both sides. The job was on the
        // last full weekend, so it is already over on whichever day this runs.
        $sunday = today()->previous(Carbon::SUNDAY);
        $saturday = $sunday->copy()->subDay();
        $startsIn = (int) today()->diffInDays($saturday);
        $barista = $this->job($employer2, 'Weekend barista for family event', JobCategory::FoodAndBeverage, 'Melaka Tengah', 90, PayType::Daily, $startsIn, 2,
            "My family is holding an engagement weekend at my aunt's house in Melaka Tengah, and I need someone to run the coffee corner on Saturday and Sunday.\n\n"
            ."You will make espresso drinks for about 60 guests and keep the counter clean. We rent the machine and buy the beans. Work is from 9 AM to 5 PM.\n\n"
            .'You should already know how to pull a shot and steam milk.', postedDaysAgo: 7 - $startsIn);
        Application::factory()->completed()->for($barista)->for($worker, 'worker')->create([
            'message' => 'I worked as a barista at a cafe in Ayer Keroh for six months and can make all the usual espresso drinks. I am free both days.',
            'applied_at' => $saturday->copy()->subDays(5)->setTime(10, 0),
            'accepted_at' => $saturday->copy()->subDays(4)->setTime(9, 0),
            'worker_finished_at' => $sunday->copy()->setTime(17, 30),
            'employer_finished_at' => $sunday->copy()->setTime(18, 0),
            'completed_at' => $sunday->copy()->setTime(18, 0),
            'approved_at' => $sunday->copy()->setTime(18, 0),
        ]);

        // A closed job whose pending applicant was cancelled.
        $closed = $this->job($employer, 'Flyer distribution', JobCategory::Other, 'Jasin', 60, PayType::Daily, 2, 1,
            "Hand out 1,000 flyers for our kopitiam around Jasin town, the bus station and the UiTM area.\n\n"
            .'Work is from 9 AM to 3 PM. Flyers and a cap are provided.', postedDaysAgo: 4);
        $closed->closeListing(Reason::NoLongerNeeded);
        Application::factory()->for($closed)->for($worker2, 'worker')->create([
            'message' => 'I live in Jasin and can cover the town centre and the UiTM area on my motorcycle.',
            'stage' => ApplicationStage::Cancelled,
            'ended_at' => now(),
            'end_reason' => Reason::JobClosed,
        ]);

        $this->pastJobs($employer, $employer2, $worker, $worker2);
    }

    /**
     * Finished jobs with reviews, for History, the Reviews pages and the
     * averages. Nurul Aina and Kopitiam Jasin have three ratings each, so their
     * average is shown. The other two have fewer and are shown as New.
     */
    private function pastJobs(User $kopitiam, User $aisyah, User $nurul, User $hafiz): void
    {
        $opening = $this->completedJob($kopitiam, $nurul, 'Crew for new branch opening', JobCategory::Event, 'Jasin', 110, PayType::Daily, 75, 2,
            "We are opening a second shop in Jasin and need crew for the first two days.\n\nYou will greet customers, hand out free kopi and keep the tables clean. Work is from 8 AM to 4 PM with lunch provided.",
            'I have been event crew at my campus and I am comfortable talking to customers. I am free on both days.');
        $this->review($opening, $kopitiam, 5, 'Friendly with customers and always on time. We would hire Nurul again.', 1);
        $this->review($opening, $nurul, 5, 'Clear instructions and a kind team. Paid on the same day.', 2);

        $birthday = $this->completedJob($aisyah, $nurul, 'Helper for birthday party', JobCategory::Event, 'Melaka Tengah', 100, PayType::Fixed, 50, 1,
            "I need one helper for my niece's birthday party at home, for about 30 children.\n\nYou will help with the decorations, serve food and clean up. The party is from 2 PM to 6 PM.",
            'I have two younger brothers and have helped at many family parties. I can come early for the decorations.');
        $this->review($birthday, $aisyah, 4, 'Very good with the children. The decorations took a little longer than planned.', 1);
        $this->review($birthday, $nurul, 5, 'Everything was ready when I arrived, and Aisyah explained what to do.', 1);

        $stock = $this->completedJob($kopitiam, $hafiz, 'Stock room packing', JobCategory::Retail, 'Jasin', 85, PayType::Daily, 40, 3,
            "Our stock room needs to be sorted and packed before a delivery.\n\nYou will count the stock, pack it into boxes and label each box. Work is from 9 AM to 5 PM.",
            'I have done warehouse packing for a year and can lift heavy boxes.');
        $this->review($stock, $kopitiam, 4, 'Works fast and labels the boxes clearly.', 2);
        $this->review($stock, $hafiz, 4, 'Good boss. The stock room is hot, so bring water.', 3);

        $menu = $this->completedJob($kopitiam, $nurul, 'Drinks menu board design', JobCategory::DesignDigital, 'Jasin', 150, PayType::Fixed, 30, 5,
            "We need a new design for the drinks menu board behind our counter.\n\nIt has four drinks with prices and must be easy to read from the door. Please send the final file as PNG.",
            'I design posters for my college club and can send a draft within two days.');
        $this->submit($menu, 'menu-board.png', 'Final menu board, ready to print.', $menu->worker_finished_at->copy()->subHour());
        $this->review($menu, $kopitiam, 5, 'Beautiful design. Customers can read it from the door.', 1);
        $this->review($menu, $nurul, 4, 'Good to work with, but the prices changed twice.', 2);

        // Aisyah did not respond, so this job was completed automatically. Only
        // one review was written, and it appeared after 7 days.
        $delivery = $this->completedJob($aisyah, $hafiz, 'Weekend dinner box delivery', JobCategory::Delivery, 'Petaling', 13, PayType::Hourly, 25, 2,
            "I need a rider for dinner box orders on one weekend, from 6 PM to 10 PM.\n\nYou need your own motorcycle and a valid licence. Most customers are within 5 km.",
            'I have my own motorcycle and have delivered food for two years.', automatic: true);
        $this->review($delivery, $hafiz, 3, 'The orders were ready on time, but I had to wait a week for the job to be completed.', 2);

        // Cancelled after acceptance. It can be reviewed, but the stars are not in the average.
        $kenduri = $this->job($kopitiam, 'Serving crew for kenduri', JobCategory::FoodAndBeverage, 'Alor Gajah', 95, PayType::Daily, -14, 1,
            "We are catering a kenduri in Alor Gajah for about 300 guests and need one more person to serve food.\n\nWork is from 10 AM to 4 PM. Lunch is provided.", postedDaysAgo: 22);
        $kenduri->forceFill(['status' => JobStatus::Closed])->save();
        $cancelled = Application::factory()->for($kenduri)->for($hafiz, 'worker')->create([
            'message' => 'I have served food at three kenduri this year and have my own transport.',
            'stage' => ApplicationStage::Cancelled,
            'applied_at' => now()->subDays(20),
            'accepted_at' => now()->subDays(19),
            'ended_at' => now()->subDays(16),
            'end_reason' => Reason::WorkerCannotCome,
        ]);
        $this->review($cancelled, $kopitiam, 2, 'Told us only two days before the event, so we had to find someone else quickly.', 2);

        // One review is written and still hidden, until Hafiz writes one or 7 days have passed.
        $garden = $this->completedJob($aisyah, $hafiz, 'Garden clearing', JobCategory::Cleaning, 'Melaka Tengah', 120, PayType::Fixed, 3, 1,
            "The garden at my family house is overgrown and needs a full clearing.\n\nYou will cut the grass, trim the hedge and pack the leaves into bags. Tools are provided.",
            'I help my uncle with his garden every month, so I know how to use a grass cutter.');
        $this->review($garden, $aisyah, 5, 'The garden looks new again. Careful with the plants too.', 1);
    }

    /**
     * A job that ended some days ago. Both parties clicked Finish job on the
     * last day, or only the Gig Worker did and it was completed automatically.
     */
    private function completedJob(User $owner, User $worker, string $title, JobCategory $category, string $district, float $pay, PayType $payType, int $endedDaysAgo, int $days, string $description, string $message, bool $automatic = false): Application
    {
        $startsIn = 1 - $endedDaysAgo - $days;
        $start = today()->addDays($startsIn);
        $end = today()->subDays($endedDaysAgo);
        $completed = $automatic
            ? $end->copy()->addDays((int) config('gigs.auto_complete_days'))->setTime(18, 0)
            : $end->copy()->setTime(18, 0);

        $job = $this->job($owner, $title, $category, $district, $pay, $payType, $startsIn, $days, $description, postedDaysAgo: 7 - $startsIn);

        return Application::factory()->completed()->for($job)->for($worker, 'worker')->create([
            'message' => $message,
            'applied_at' => $start->copy()->subDays(5)->setTime(10, 0),
            'accepted_at' => $start->copy()->subDays(4)->setTime(9, 0),
            'worker_finished_at' => $end->copy()->setTime(17, 30),
            'employer_finished_at' => $automatic ? null : $completed,
            'completed_at' => $completed,
            'approved_at' => $completed,
            'approval_method' => $automatic ? ApprovalMethod::Automatic : ApprovalMethod::Manual,
        ]);
    }

    /**
     * A review written some days after the job was completed or cancelled.
     */
    private function review(Application $application, User $reviewer, int $rating, string $text, int $daysLater): void
    {
        $review = new Review(['rating' => $rating, 'review_text' => $text]);
        $review->application_id = $application->id;
        $review->reviewer_id = $reviewer->id;
        $review->reviewee_id = $application->otherParty($reviewer)->id;
        $review->created_at = ($application->completed_at ?? $application->ended_at)->copy()->addDays($daysLater);
        $review->save();
    }

    /**
     * One submission with a sample file from database/seeders/files, copied to
     * the private disk like a real upload.
     */
    private function submit(Application $application, string $file, string $note, Carbon $at): void
    {
        $contents = file_get_contents(__DIR__.'/files/'.$file);
        $path = "submissions/{$application->id}/demo-{$file}";
        Storage::disk('local')->put($path, $contents);

        Submission::factory()->for($application)->create(['note' => $note, 'submitted_at' => $at])
            ->files()->create([
                'original_name' => $file,
                'stored_path' => $path,
                'file_type' => 'image/png',
                'file_size' => strlen($contents),
            ]);
    }

    private function job(User $owner, string $title, JobCategory $category, string $district, float $pay, PayType $payType, int $startsIn, int $days, string $description, int $postedDaysAgo = 0): Job
    {
        $start = now()->addDays($startsIn)->startOfDay();

        return Job::factory()->for($owner, 'employer')->create([
            'title' => $title,
            'category' => $category,
            'location_id' => Location::where('district', $district)->value('id'),
            'description' => $description,
            'pay_rate' => $pay,
            'pay_type' => $payType,
            'start_date' => $start->toDateString(),
            'end_date' => $start->copy()->addDays($days - 1)->toDateString(),
            'created_at' => now()->subDays($postedDaysAgo),
        ]);
    }
}
